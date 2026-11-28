<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * TimeShift Lite (local_timeshift)
 *
 * @package     local_timeshift
 * @copyright   2026 EduPlugins Studio
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_timeshift;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

/**
 * External functions for local_timeshift.
 */
class external extends \external_api {
    /**
     * Maximum number of reorder operations allowed in a single call.
     */
    private const MAX_REORDERS = 500;

    /**
     * Maximum number of activity update items allowed in a single call.
     */
    private const MAX_UPDATES = 1000;

    /**
     * Parameters for update_activities
     *
     * @return \external_function_parameters
     */
    public static function update_activities_parameters() {
        return new \external_function_parameters([
            'courseid' => new \external_value(PARAM_INT, 'The course id'),
            'updates'  => new \external_multiple_structure(
                new \external_single_structure([
                    'cmid'           => new \external_value(PARAM_INT, 'The course module id'),
                    'newname'        => new \external_value(PARAM_TEXT, 'The new name of the activity', VALUE_OPTIONAL),
                    'allowfromdate'  => new \external_value(PARAM_INT, 'The allow from date', VALUE_OPTIONAL),
                    'duedate'        => new \external_value(PARAM_INT, 'The due date', VALUE_OPTIONAL),
                    'cutoffdate'     => new \external_value(PARAM_INT, 'The cutoff date', VALUE_OPTIONAL),
                    'allowfromlocal' => new \external_value(
                        PARAM_RAW_TRIMMED,
                        'Local ISO datetime in user Moodle timezone for allow from date',
                        VALUE_OPTIONAL
                    ),
                    'duelocal'       => new \external_value(
                        PARAM_RAW_TRIMMED,
                        'Local ISO datetime in user Moodle timezone for due date',
                        VALUE_OPTIONAL
                    ),
                    'cutofflocal'    => new \external_value(
                        PARAM_RAW_TRIMMED,
                        'Local ISO datetime in user Moodle timezone for cutoff date',
                        VALUE_OPTIONAL
                    ),
                ])
            ),
            'reorders' => new \external_multiple_structure(
                new \external_single_structure([
                    'cmid' => new \external_value(PARAM_INT, 'The course module id to move'),
                    'beforecmid' => new \external_value(PARAM_INT, 'Move before this course module id', VALUE_DEFAULT, 0),
                    'targetcmid' => new \external_value(PARAM_INT, 'Move to end of section of this cmid', VALUE_DEFAULT, 0),
                    'targetsectionnum' => new \external_value(
                        PARAM_INT,
                        'Move to end of this section number',
                        VALUE_DEFAULT,
                        -1
                    ),
                ]),
                'List of reorder operations',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Update activities atomically with capability and batch-size validation.
     *
     * @param int $courseid The course ID
     * @param array $updates List of activity update payloads
     * @param array $reorders List of reorder operations
     * @return array Operation status and optional message
     * @throws \invalid_parameter_exception If parameters or batch sizes are invalid
     * @throws \required_capability_exception If required capabilities are missing
     */
    public static function update_activities($courseid, $updates, $reorders = []) {
        global $DB, $CFG;

        $params = self::validate_parameters(self::update_activities_parameters(), [
            'courseid' => $courseid,
            'updates'  => $updates,
            'reorders' => $reorders,
        ]);

        $courseid = (int)$params['courseid'];
        $updates = $params['updates'];
        $reordersarray = $params['reorders'];

        $context = \context_course::instance($courseid);
        self::validate_context($context);
        require_capability('local/timeshift:manage', $context);
        require_capability('moodle/course:manageactivities', $context);

        if (count($reordersarray) > self::MAX_REORDERS) {
            throw new \invalid_parameter_exception('Too many reorder operations.');
        }
        if (count($updates) > self::MAX_UPDATES) {
            throw new \invalid_parameter_exception('Too many update operations.');
        }

        // Deduplicate updates by cmid so repeated entries cannot amplify database/log writes.
        $dedupedupdates = [];
        foreach ($updates as $update) {
            $cmid = (int)$update['cmid'];
            if ($cmid <= 0) {
                continue;
            }
            if (!isset($dedupedupdates[$cmid])) {
                $dedupedupdates[$cmid] = $update;
            } else {
                $dedupedupdates[$cmid] = array_merge($dedupedupdates[$cmid], $update);
            }
        }

        $success = true;
        $errormsg = '';
        $transaction = null;

        try {
            require_once($CFG->dirroot . '/course/lib.php');
            $transaction = $DB->start_delegated_transaction();

            if (!empty($reordersarray)) {
                foreach ($reordersarray as $move) {
                    self::process_reorder($move, $courseid, $context);
                }
            }

            $usertz = \core_date::get_user_timezone_object();
            foreach ($dedupedupdates as $cmid => $update) {
                $newname = isset($update['newname']) ? $update['newname'] : '';
                $allowfromdate = self::resolve_timestamp($update, 'allowfromlocal', 'allowfromdate', $usertz);
                $duedate = self::resolve_timestamp($update, 'duelocal', 'duedate', $usertz);
                $cutoffdate = self::resolve_timestamp($update, 'cutofflocal', 'cutoffdate', $usertz);

                \local_timeshift\manager::update_activity(
                    $cmid,
                    $courseid,
                    $newname,
                    $duedate,
                    $allowfromdate,
                    $cutoffdate
                );
            }

            $transaction->allow_commit();
            rebuild_course_cache($courseid, true);
        } catch (\Throwable $e) {
            if ($transaction !== null && !$transaction->is_disposed()) {
                try {
                    $transaction->rollback($e);
                } catch (\Throwable $rollbackex) {
                    unset($rollbackex);
                }
            }
            rebuild_course_cache($courseid, true);

            if ($e instanceof \required_capability_exception || $e instanceof \invalid_parameter_exception) {
                throw $e;
            }
            debugging('local_timeshift_update_activities error: ' . $e->getMessage(), DEBUG_DEVELOPER);
            $success = false;
            $errormsg = get_string('errorupdate', 'local_timeshift');
        }

        return [
            'success' => $success,
            'message' => $errormsg,
        ];
    }

    /**
     * Validates permissions and executes a single module reorder operation.
     *
     * @param array $move Reorder operation payload
     * @param int $courseid Course ID
     * @param \context_course $coursecontext Course context
     * @return void
     * @throws \required_capability_exception If source module or target section permissions are missing
     */
    private static function process_reorder(array $move, int $courseid, \context_course $coursecontext): void {
        global $DB;

        $cmid = (int)$move['cmid'];
        if ($cmid <= 0) {
            return;
        }
        $beforecmid = (int)$move['beforecmid'];
        $targetcmid = (int)$move['targetcmid'];
        $targetsectionnum = (int)$move['targetsectionnum'];

        $mod = get_coursemodule_from_id('', $cmid, $courseid, true, IGNORE_MISSING);
        if (
            !$mod ||
            !empty($mod->deletioninprogress) ||
            !in_array($mod->modname, \local_timeshift\manager::SUPPORTED_MODULES, true)
        ) {
            return;
        }

        $modcontext = \context_module::instance($mod->id);
        require_capability('moodle/course:manageactivities', $modcontext);
        if (empty($mod->visible)) {
            require_capability('moodle/course:viewhiddenactivities', $modcontext);
        }

        $sourcesection = $DB->get_record('course_sections', ['id' => $mod->section, 'course' => $courseid], '*', IGNORE_MISSING);
        if ($sourcesection) {
            if (empty($sourcesection->visible)) {
                require_capability('moodle/course:viewhiddensections', $coursecontext);
            }
            if (!\local_timeshift\manager::validate_delegated_section_access($sourcesection, $courseid)) {
                return;
            }
        }

        $section = null;
        $beforemod = null;

        if ($beforecmid > 0 && $beforecmid !== $cmid) {
            $candidate = get_coursemodule_from_id('', $beforecmid, $courseid, true, IGNORE_MISSING);
            if ($candidate && empty($candidate->deletioninprogress)) {
                $section = $DB->get_record(
                    'course_sections',
                    ['id' => $candidate->section, 'course' => $courseid],
                    '*',
                    IGNORE_MISSING
                );
                $beforemod = $candidate;
            }
        } else if ($targetcmid > 0 && $targetcmid !== $cmid) {
            $targetmod = get_coursemodule_from_id('', $targetcmid, $courseid, true, IGNORE_MISSING);
            if ($targetmod && empty($targetmod->deletioninprogress)) {
                $section = $DB->get_record(
                    'course_sections',
                    ['id' => $targetmod->section, 'course' => $courseid],
                    '*',
                    IGNORE_MISSING
                );
            }
        } else if ($targetsectionnum >= 0) {
            $section = $DB->get_record(
                'course_sections',
                ['course' => $courseid, 'section' => $targetsectionnum],
                '*',
                IGNORE_MISSING
            );
        }

        if (!$section) {
            return;
        }

        if (empty($section->visible)) {
            require_capability('moodle/course:viewhiddensections', $coursecontext);
            if (!empty($mod->visible)) {
                require_capability('moodle/course:activityvisibility', $modcontext);
            }
        }

        $modisvisible = !empty($mod->visible);
        if (
            !\local_timeshift\manager::validate_delegated_section_access(
                $section,
                $courseid,
                true,
                $modisvisible,
                $modcontext
            )
        ) {
            return;
        }

        moveto_module($mod, $section, $beforemod);
    }

    /**
     * Resolves a date field from either a Moodle-user-timezone ISO string or a raw Unix timestamp.
     *
     * @param array $update Single activity update payload
     * @param string $localkey Key for local ISO string parameter
     * @param string $tskey Key for integer timestamp parameter
     * @param \DateTimeZone $usertz User's Moodle timezone
     * @return int|null Resolved Unix timestamp (0 to clear), or null if omitted
     * @throws \invalid_parameter_exception If the local datetime string is malformed
     */
    private static function resolve_timestamp(
        array $update,
        string $localkey,
        string $tskey,
        \DateTimeZone $usertz
    ): ?int {
        if (array_key_exists($localkey, $update) && $update[$localkey] !== null) {
            $localstr = $update[$localkey];
            if ($localstr === '') {
                return 0;
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $localstr)) {
                throw new \invalid_parameter_exception('Invalid local datetime format.');
            }
            $dt = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', substr($localstr, 0, 16), $usertz);
            $errors = \DateTimeImmutable::getLastErrors();
            if (
                !$dt ||
                (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            ) {
                throw new \invalid_parameter_exception('Invalid calendar date value.');
            }
            $ts = $dt->getTimestamp();
            if ($ts < 0) {
                throw new \invalid_parameter_exception('Activity dates cannot be negative.');
            }
            return $ts;
        }

        return isset($update[$tskey]) ? (int)$update[$tskey] : null;
    }

    /**
     * Returns description of method result value
     *
     * @return \external_description
     */
    public static function update_activities_returns() {
        return new \external_single_structure([
            'success' => new \external_value(PARAM_BOOL, 'True if successful'),
            'message' => new \external_value(PARAM_TEXT, 'Error message if failed', VALUE_OPTIONAL),
        ]);
    }
}
