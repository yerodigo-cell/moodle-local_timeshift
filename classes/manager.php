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

/**
 * Manager class for reading and updating supported course activities.
 */
class manager {
    /**
     * Activity modules supported by TimeShift Lite.
     *
     * @var string[]
     */
    public const SUPPORTED_MODULES = ['assign', 'quiz', 'forum'];

    /**
     * Checks if the current Moodle version supports the 'duedate' field in the quiz table (Moodle 5.3+).
     *
     * @return bool True if the quiz table has a duedate column
     */
    public static function quiz_supports_duedate() {
        global $DB;
        $columns = $DB->get_columns('quiz');
        return is_array($columns) && array_key_exists('duedate', $columns);
    }

    /**
     * Checks whether the current user can view and manage a delegated section (e.g. mod_subsection).
     *
     * @param \section_info|\stdClass $sectioninfo Section metadata
     * @param \course_modinfo $modinfo Course module info instance
     * @return bool True if accessible
     */
    public static function can_access_delegated_section($sectioninfo, \course_modinfo $modinfo): bool {
        if (empty($sectioninfo->component)) {
            return true;
        }
        if ($sectioninfo->component !== 'mod_subsection') {
            return true;
        }
        foreach ($modinfo->cms as $cm) {
            if (
                $cm->modname === 'subsection' &&
                ((int)$sectioninfo->itemid === (int)$cm->instance || (int)$sectioninfo->itemid === (int)$cm->id)
            ) {
                if (!empty($cm->deletioninprogress)) {
                    return false;
                }
                $subcontext = \context_module::instance($cm->id);
                if (!has_capability('moodle/course:manageactivities', $subcontext)) {
                    return false;
                }
                if (!$cm->visible && !has_capability('moodle/course:viewhiddenactivities', $subcontext)) {
                    return false;
                }
                return true;
            }
        }
        return false;
    }

    /**
     * Enforces capabilities on a delegated subsection, throwing if unauthorized or invalid.
     *
     * @param \stdClass $section Course section record
     * @param int $courseid Course ID
     * @param bool $checkvisibilitychange Whether moving into a hidden subsection affects module visibility
     * @param bool $modisvisible Whether the moved module is currently visible
     * @param \context_module|null $modcontext Module context of the moved activity
     * @return bool True if valid and accessible, false if target subsection is missing or being deleted
     * @throws \required_capability_exception If required capabilities are missing
     */
    public static function validate_delegated_section_access(
        \stdClass $section,
        int $courseid,
        bool $checkvisibilitychange = false,
        bool $modisvisible = false,
        ?\context_module $modcontext = null
    ): bool {
        if (empty($section->component) || $section->component !== 'mod_subsection') {
            return true;
        }
        $modinfo = get_fast_modinfo($courseid);
        foreach ($modinfo->cms as $subcm) {
            if (
                $subcm->modname === 'subsection' &&
                ((int)$section->itemid === (int)$subcm->instance || (int)$section->itemid === (int)$subcm->id)
            ) {
                if (!empty($subcm->deletioninprogress)) {
                    return false;
                }
                $subcontext = \context_module::instance($subcm->id);
                require_capability('moodle/course:manageactivities', $subcontext);
                if (empty($subcm->visible)) {
                    require_capability('moodle/course:viewhiddenactivities', $subcontext);
                    if ($checkvisibilitychange && $modisvisible && $modcontext !== null) {
                        require_capability('moodle/course:activityvisibility', $modcontext);
                    }
                }
                return true;
            }
        }
        return false;
    }

    /**
     * Retrieves all supported activities of a course with their current dates.
     *
     * @param int $courseid The course ID
     * @return array Array of activity objects
     */
    public static function get_course_activities($courseid) {
        global $DB;

        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
        $coursecontext = \context_course::instance($courseid);
        $canviewhiddensections = has_capability('moodle/course:viewhiddensections', $coursecontext);
        $modinfo = get_fast_modinfo($course);
        $activities = [];
        $quizsupportsduedate = self::quiz_supports_duedate();

        foreach ($modinfo->cms as $cm) {
            if ($cm->deletioninprogress) {
                continue;
            }

            $modname = $cm->modname;
            if (!in_array($modname, self::SUPPORTED_MODULES, true)) {
                continue;
            }

            $sectioninfo = $modinfo->get_section_info($cm->sectionnum, IGNORE_MISSING);
            if ($sectioninfo && !$sectioninfo->visible && !$canviewhiddensections) {
                continue;
            }
            if ($sectioninfo && !self::can_access_delegated_section($sectioninfo, $modinfo)) {
                continue;
            }

            $modcontext = \context_module::instance($cm->id);
            if (!has_capability('moodle/course:manageactivities', $modcontext)) {
                continue;
            }
            if (!$cm->visible && !has_capability('moodle/course:viewhiddenactivities', $modcontext)) {
                continue;
            }

            $instanceid = $cm->instance;
            $duedate = 0;
            $allowfromdate = 0;
            $cutoffdate = 0;

            if ($modname === 'assign') {
                $assign = $DB->get_record('assign', ['id' => $instanceid], 'duedate, allowsubmissionsfromdate, cutoffdate');
                if ($assign) {
                    $duedate = $assign->duedate;
                    $allowfromdate = $assign->allowsubmissionsfromdate;
                    if (isset($assign->cutoffdate)) {
                        $cutoffdate = $assign->cutoffdate;
                    }
                }
            } else if ($modname === 'quiz') {
                $fields = $quizsupportsduedate ? 'timeopen, duedate, timeclose' : 'timeopen, timeclose';
                $quiz = $DB->get_record('quiz', ['id' => $instanceid], $fields);
                if ($quiz) {
                    $allowfromdate = $quiz->timeopen;
                    if ($quizsupportsduedate) {
                        $duedate = $quiz->duedate;
                        $cutoffdate = $quiz->timeclose;
                    } else {
                        $duedate = $quiz->timeclose;
                    }
                }
            } else if ($modname === 'forum') {
                $forum = $DB->get_record('forum', ['id' => $instanceid]);
                if ($forum && isset($forum->duedate)) {
                    $duedate = $forum->duedate;
                }
                if ($forum && isset($forum->cutoffdate)) {
                    $cutoffdate = $forum->cutoffdate;
                }
            }

            $status = 0;
            if ($cm->visible) {
                $status = isset($cm->visibleoncoursepage) && !$cm->visibleoncoursepage ? 2 : 1;
            }

            $activities[$cm->id] = (object)[
                'cmid' => $cm->id,
                'modname' => $modname,
                'modfullname' => $cm->get_module_type_name(),
                'instance' => $instanceid,
                'name' => $cm->name,
                'status' => $status,
                'iconurl' => $cm->get_icon_url()->out(false),
                'duedate' => $duedate,
                'allowfromdate' => $allowfromdate,
                'cutoffdate' => $cutoffdate,
                'availability' => $cm->availability,
                'sectionnum' => $cm->sectionnum,
            ];
        }

        return $activities;
    }

    /**
     * Safely updates the name and dates of an activity.
     *
     * @param int $cmid The course module ID
     * @param int $courseid The course ID to validate against
     * @param string $newname The new name of the activity
     * @param int|null $duedate The new due date
     * @param int|null $allowfromdate The new allow from date
     * @param int|null $cutoffdate The new cutoff date
     * @return bool True if successful
     * @throws \invalid_parameter_exception If activity name or dates are invalid
     * @throws \required_capability_exception If the user lacks module edit permission
     */
    public static function update_activity(
        $cmid,
        $courseid,
        $newname,
        $duedate,
        $allowfromdate,
        $cutoffdate = null
    ) {
        global $DB, $CFG;

        $cm = get_coursemodule_from_id('', $cmid, $courseid, true, IGNORE_MISSING);
        if (!$cm || !empty($cm->deletioninprogress) || !in_array($cm->modname, self::SUPPORTED_MODULES, true)) {
            return false;
        }

        $coursecontext = \context_course::instance($courseid);
        require_capability('local/timeshift:manage', $coursecontext);

        $modcontext = \context_module::instance($cm->id);
        require_capability('moodle/course:manageactivities', $modcontext);
        if (empty($cm->visible)) {
            require_capability('moodle/course:viewhiddenactivities', $modcontext);
        }

        $section = $DB->get_record('course_sections', ['id' => $cm->section, 'course' => $courseid], '*', IGNORE_MISSING);
        if ($section) {
            if (empty($section->visible)) {
                require_capability('moodle/course:viewhiddensections', $coursecontext);
            }
            if (!self::validate_delegated_section_access($section, (int)$courseid)) {
                return false;
            }
        }

        $newname = is_string($newname) ? trim(clean_param($newname, PARAM_TEXT)) : '';
        if ($newname !== '' && \core_text::strlen($newname) > 255) {
            throw new \invalid_parameter_exception('Activity name exceeds maximum length.');
        }

        $allowfromdate = $allowfromdate !== null ? (int)$allowfromdate : null;
        $duedate = $duedate !== null ? (int)$duedate : null;
        $cutoffdate = $cutoffdate !== null ? (int)$cutoffdate : null;

        if (
            ($allowfromdate !== null && $allowfromdate < 0) ||
            ($duedate !== null && $duedate < 0) ||
            ($cutoffdate !== null && $cutoffdate < 0)
        ) {
            throw new \invalid_parameter_exception('Activity dates cannot be negative.');
        }

        $modname = $cm->modname;
        $instanceid = (int)$cm->instance;
        $record = $DB->get_record($modname, ['id' => $instanceid], '*', IGNORE_MISSING);
        if (!$record) {
            return false;
        }

        $quizsupportsduedate = ($modname === 'quiz') ? self::quiz_supports_duedate() : false;
        self::validate_activity_dates($modname, $record, $duedate, $allowfromdate, $cutoffdate, $quizsupportsduedate);

        $oldname = $record->name;
        $namechanged = ($newname !== '' && $oldname !== $newname);
        $dateschanged = self::apply_date_changes(
            $modname,
            $record,
            $duedate,
            $allowfromdate,
            $cutoffdate,
            $quizsupportsduedate
        );

        if (!$namechanged && !$dateschanged) {
            return true;
        }

        if ($namechanged) {
            $record->name = $newname;
            $cm->name = $newname;
        }

        if (property_exists($record, 'timemodified')) {
            $record->timemodified = time();
        }

        $DB->update_record($modname, $record);

        if ($namechanged) {
            $modlib = $CFG->dirroot . '/mod/' . $modname . '/lib.php';
            if (file_exists($modlib)) {
                require_once($modlib);
                $gradeupdatefunc = $modname . '_grade_item_update';
                if (function_exists($gradeupdatefunc)) {
                    $graderecord = clone $record;
                    if (!isset($graderecord->cmidnumber)) {
                        $graderecord->cmidnumber = $cm->idnumber;
                    }
                    $gradeupdatefunc($graderecord);
                }
            }
        }

        if ($modname === 'quiz' && $dateschanged) {
            $quizlocallib = $CFG->dirroot . '/mod/quiz/locallib.php';
            if (file_exists($quizlocallib)) {
                require_once($quizlocallib);
                if (function_exists('quiz_update_open_attempts')) {
                    quiz_update_open_attempts(['quizid' => $record->id]);
                }
            }
        }

        self::sync_module_calendar($modname, $record, $cm, $modcontext, (int)$courseid, $quizsupportsduedate);

        if (class_exists('\core\event\course_module_updated')) {
            \core\event\course_module_updated::create_from_cm($cm, $modcontext)->trigger();
        }

        return true;
    }

    /**
     * Applies any changed date values onto the in-memory activity record.
     *
     * @param string $modname Module name
     * @param \stdClass $record Activity DB record (modified in place)
     * @param int|null $duedate New due date or null if unchanged
     * @param int|null $allowfromdate New allow-from/open date or null if unchanged
     * @param int|null $cutoffdate New cutoff/close date or null if unchanged
     * @param bool $quizsupportsduedate Whether quiz has a separate duedate column
     * @return bool True if at least one date column actually changed
     */
    private static function apply_date_changes(
        string $modname,
        \stdClass $record,
        ?int $duedate,
        ?int $allowfromdate,
        ?int $cutoffdate,
        bool $quizsupportsduedate
    ): bool {
        $changed = false;

        if ($modname === 'assign') {
            if ($duedate !== null && (int)$record->duedate !== $duedate) {
                $record->duedate = $duedate;
                $changed = true;
            }
            if ($allowfromdate !== null && (int)$record->allowsubmissionsfromdate !== $allowfromdate) {
                $record->allowsubmissionsfromdate = $allowfromdate;
                $changed = true;
            }
            if ($cutoffdate !== null && isset($record->cutoffdate) && (int)$record->cutoffdate !== $cutoffdate) {
                $record->cutoffdate = $cutoffdate;
                $changed = true;
            }
        } else if ($modname === 'quiz') {
            if ($allowfromdate !== null && (int)$record->timeopen !== $allowfromdate) {
                $record->timeopen = $allowfromdate;
                $changed = true;
            }
            if ($quizsupportsduedate) {
                if ($duedate !== null && (int)$record->duedate !== $duedate) {
                    $record->duedate = $duedate;
                    $changed = true;
                }
                if ($cutoffdate !== null && (int)$record->timeclose !== $cutoffdate) {
                    $record->timeclose = $cutoffdate;
                    $changed = true;
                }
            } else {
                if ($duedate !== null && (int)$record->timeclose !== $duedate) {
                    $record->timeclose = $duedate;
                    $changed = true;
                }
            }
        } else if ($modname === 'forum') {
            if (isset($record->duedate) && $duedate !== null && (int)$record->duedate !== $duedate) {
                $record->duedate = $duedate;
                $changed = true;
            }
            if (isset($record->cutoffdate) && $cutoffdate !== null && (int)$record->cutoffdate !== $cutoffdate) {
                $record->cutoffdate = $cutoffdate;
                $changed = true;
            }
        }

        return $changed;
    }

    /**
     * Validates activity date inputs and chronological order against existing values.
     *
     * @param string $modname The module name
     * @param \stdClass $record The current module instance record
     * @param int|null $duedate The new due date
     * @param int|null $allowfromdate The new allow-from/open date
     * @param int|null $cutoffdate The new cutoff/close date
     * @param bool $quizsupportsduedate Whether quiz has a separate duedate column
     * @return void
     * @throws \invalid_parameter_exception If dates violate chronological order
     */
    private static function validate_activity_dates(
        string $modname,
        \stdClass $record,
        ?int $duedate,
        ?int $allowfromdate,
        ?int $cutoffdate,
        bool $quizsupportsduedate
    ): void {
        if ($modname === 'assign') {
            $effopen = $allowfromdate !== null ? $allowfromdate : (int)$record->allowsubmissionsfromdate;
            $effdue = $duedate !== null ? $duedate : (int)$record->duedate;
            $effcutoff = isset($record->cutoffdate)
                ? ($cutoffdate !== null ? $cutoffdate : (int)$record->cutoffdate)
                : 0;
            self::validate_date_order($effopen, $effdue, $effcutoff);
        } else if ($modname === 'quiz') {
            $effopen = $allowfromdate !== null ? $allowfromdate : (int)$record->timeopen;
            if ($quizsupportsduedate) {
                $effdue = $duedate !== null ? $duedate : (int)$record->duedate;
                $effclose = $cutoffdate !== null ? $cutoffdate : (int)$record->timeclose;
                self::validate_date_order($effopen, $effdue, $effclose);
            } else {
                $effclose = $duedate !== null ? $duedate : (int)$record->timeclose;
                self::validate_date_order($effopen, 0, $effclose);
            }
        } else if ($modname === 'forum') {
            $effdue = isset($record->duedate)
                ? ($duedate !== null ? $duedate : (int)$record->duedate)
                : 0;
            $effcutoff = isset($record->cutoffdate)
                ? ($cutoffdate !== null ? $cutoffdate : (int)$record->cutoffdate)
                : 0;
            self::validate_date_order(0, $effdue, $effcutoff);
        }
    }

    /**
     * Validates that open, due, and cutoff timestamps are in chronological order.
     *
     * @param int $open Open/allow-from timestamp (0 if unset)
     * @param int $due Due timestamp (0 if unset)
     * @param int $cutoff Cutoff/close timestamp (0 if unset)
     * @return void
     * @throws \invalid_parameter_exception If timestamps are out of order
     */
    private static function validate_date_order(int $open, int $due, int $cutoff): void {
        if ($open > 0 && $due > 0 && $open > $due) {
            throw new \invalid_parameter_exception('Open date cannot be after due date.');
        }
        if ($due > 0 && $cutoff > 0 && $due > $cutoff) {
            throw new \invalid_parameter_exception('Due date cannot be after cutoff date.');
        }
        if ($open > 0 && $cutoff > 0 && $open > $cutoff) {
            throw new \invalid_parameter_exception('Open date cannot be after cutoff date.');
        }
    }

    /**
     * Synchronizes module calendar events using Moodle's native module and calendar APIs.
     *
     * Ensures hidden module visibility is respected and internal cut-off grace dates are never exposed.
     *
     * @param string $modname Module name
     * @param \stdClass $record Updated module record
     * @param \stdClass $cm Course module object
     * @param \context_module $modcontext Module context
     * @param int $courseid Course ID
     * @param bool $quizsupportsduedate Whether quiz supports a separate duedate field
     * @return void
     */
    private static function sync_module_calendar(
        string $modname,
        \stdClass $record,
        \stdClass $cm,
        \context_module $modcontext,
        int $courseid,
        bool $quizsupportsduedate
    ): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/calendar/lib.php');

        // Clean up any non-standard cut-off or allow-from events left by older plugin versions.
        if ($modname === 'assign' || $modname === 'forum') {
            $nonstandardtypes = ($modname === 'assign') ? ['cutoff', 'allowsubmissionsfrom'] : ['cutoff'];
            [$insql, $inparams] = $DB->get_in_or_equal($nonstandardtypes, SQL_PARAMS_NAMED);
            $params = array_merge([
                'modulename' => $modname,
                'instance' => (int)$record->id,
                'courseid' => $courseid,
            ], $inparams);
            $legacyevents = $DB->get_records_select(
                'event',
                "modulename = :modulename AND instance = :instance AND courseid = :courseid " .
                "AND groupid = 0 AND userid = 0 AND eventtype $insql",
                $params
            );
            foreach ($legacyevents as $legacy) {
                $calevent = \calendar_event::load($legacy->id);
                $calevent->delete();
            }
        }

        if ($modname === 'assign') {
            $assignlocallib = $CFG->dirroot . '/mod/assign/locallib.php';
            if (file_exists($assignlocallib)) {
                require_once($assignlocallib);
                if (class_exists('\assign')) {
                    $course = get_course($courseid);
                    $assign = new \assign($modcontext, $cm, $course);
                    $assign->update_calendar($cm->id);
                    return;
                }
            }
            self::sync_fallback_calendar_event('assign', $record, $courseid, 'due', (int)$record->duedate, (int)$cm->visible);
        } else if ($modname === 'quiz') {
            $quizlib = $CFG->dirroot . '/mod/quiz/lib.php';
            if (file_exists($quizlib)) {
                require_once($quizlib);
                if (function_exists('quiz_update_events')) {
                    $quizforcal = clone $record;
                    $quizforcal->coursemodule = (int)$cm->id;
                    quiz_update_events($quizforcal);
                    return;
                }
            }
            self::sync_fallback_calendar_event('quiz', $record, $courseid, 'open', (int)$record->timeopen, (int)$cm->visible);
            if ($quizsupportsduedate) {
                self::sync_fallback_calendar_event('quiz', $record, $courseid, 'due', (int)$record->duedate, (int)$cm->visible);
            }
            self::sync_fallback_calendar_event('quiz', $record, $courseid, 'close', (int)$record->timeclose, (int)$cm->visible);
        } else if ($modname === 'forum') {
            $forumlocallib = $CFG->dirroot . '/mod/forum/locallib.php';
            if (file_exists($forumlocallib)) {
                require_once($forumlocallib);
                if (function_exists('forum_update_calendar')) {
                    forum_update_calendar($record, (int)$cm->id);
                    return;
                }
            }
            $forumdue = isset($record->duedate) ? (int)$record->duedate : 0;
            self::sync_fallback_calendar_event('forum', $record, $courseid, 'due', $forumdue, (int)$cm->visible);
        }
    }

    /**
     * Fallback calendar synchronization using Moodle's calendar_event API and module visibility.
     *
     * @param string $modname Module name
     * @param \stdClass $record Activity record
     * @param int $courseid Course ID
     * @param string $eventtype Calendar event type
     * @param int $timestamp Event timestamp (0 to delete)
     * @param int $visible Visibility flag from course_modules (1 or 0)
     * @return void
     */
    private static function sync_fallback_calendar_event(
        string $modname,
        \stdClass $record,
        int $courseid,
        string $eventtype,
        int $timestamp,
        int $visible
    ): void {
        global $DB;

        $events = $DB->get_records('event', [
            'modulename' => $modname,
            'instance' => (int)$record->id,
            'eventtype' => $eventtype,
            'courseid' => $courseid,
            'groupid' => 0,
            'userid' => 0,
        ]);

        if ($timestamp > 0) {
            $eventdata = new \stdClass();
            $eventdata->name = $record->name;
            $eventdata->timestart = $timestamp;
            $eventdata->timesort = $timestamp;
            $eventdata->visible = $visible ? 1 : 0;

            if ($events) {
                foreach ($events as $existing) {
                    $calevent = \calendar_event::load($existing->id);
                    $calevent->update($eventdata, false);
                }
            } else {
                $eventdata->description = '';
                $eventdata->format = FORMAT_HTML;
                $eventdata->courseid = $courseid;
                $eventdata->groupid = 0;
                $eventdata->userid = 0;
                $eventdata->modulename = $modname;
                $eventdata->instance = (int)$record->id;
                $eventdata->eventtype = $eventtype;
                $eventdata->timeduration = 0;
                $eventdata->type = CALENDAR_EVENT_TYPE_ACTION;
                \calendar_event::create($eventdata, false);
            }
        } else if ($events) {
            foreach ($events as $existing) {
                $calevent = \calendar_event::load($existing->id);
                $calevent->delete();
            }
        }
    }
}
