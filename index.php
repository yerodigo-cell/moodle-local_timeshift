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

require_once('../../config.php');
// phpcs:disable moodle.Files.LineLength.TooLong
// phpcs:disable moodle.Files.LineLength.MaxExceeded
// phpcs:disable moodle.Commenting.MissingDocblock.File

$courseid = required_param('courseid', PARAM_INT);

require_login($courseid);
$context = context_course::instance($courseid);
require_capability('local/timeshift:manage', $context);
require_capability('moodle/course:manageactivities', $context);

$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);

$PAGE->set_url(new moodle_url('/local/timeshift/index.php', ['courseid' => $courseid]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('pagetitle', 'local_timeshift'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$activities = \local_timeshift\manager::get_course_activities($courseid);

$modinfo = get_fast_modinfo($course);

echo $OUTPUT->header();

$iconurl = new moodle_url('/local/timeshift/pix/icon.png');
$helpicon = $OUTPUT->help_icon('pagedescription', 'local_timeshift');

$activitiesbysection = [];
foreach ($activities as $act) {
    $sec = $act->sectionnum;
    if (!isset($activitiesbysection[$sec])) {
        $activitiesbysection[$sec] = [];
    }
    $activitiesbysection[$sec][] = $act;
}

$allsectionsraw = $modinfo->get_section_info_all();

// Reorder sections so delegated sections (e.g. subsections) appear immediately after they are defined in their parent section.
$orderedsecnums = [];
foreach ($allsectionsraw as $secnum => $sectioninfo) {
    // Only process root sections first.
    if (empty($sectioninfo->component)) {
        $orderedsecnums[] = $secnum;
        if (!empty($sectioninfo->sequence)) {
            $cmids = explode(',', $sectioninfo->sequence);
            foreach ($cmids as $cmid) {
                if (empty($cmid) || !isset($modinfo->cms[$cmid])) {
                    continue;
                }
                $cm = $modinfo->cms[$cmid];
                if ($cm->modname === 'subsection') {
                    // Find the delegated section for this subsection.
                    foreach ($allsectionsraw as $subsecnum => $subsecinfo) {
                        if ($subsecinfo->component === 'mod_subsection' && ($subsecinfo->itemid == $cm->id || $subsecinfo->itemid == $cm->instance)) {
                            $orderedsecnums[] = $subsecnum;
                        }
                    }
                }
            }
        }
    }
}

// Add any remaining sections (fallback for unexpected delegated sections).
foreach ($allsectionsraw as $secnum => $sectioninfo) {
    if (!in_array($secnum, $orderedsecnums)) {
        $orderedsecnums[] = $secnum;
    }
}

$sectionsdata = [];
$quizsupportsduedate = \local_timeshift\manager::quiz_supports_duedate();
$canviewhiddensections = has_capability('moodle/course:viewhiddensections', $context);
$usertz = \core_date::get_user_timezone_object();
$formatlocaldate = static function ($timestamp) use ($usertz): string {
    if (empty($timestamp)) {
        return '';
    }
    return (new \DateTimeImmutable('@' . (int)$timestamp))->setTimezone($usertz)->format('Y-m-d\TH:i');
};

foreach ($orderedsecnums as $secnum) {
    $sectioninfo = $allsectionsraw[$secnum];
    if (!$sectioninfo->visible && !$canviewhiddensections) {
        continue;
    }
    if (!\local_timeshift\manager::can_access_delegated_section($sectioninfo, $modinfo)) {
        continue;
    }
    $sectionacts = isset($activitiesbysection[$secnum]) ? $activitiesbysection[$secnum] : [];

    $issubsection = !empty($sectioninfo->component);
    $secname = get_section_name($course, $sectioninfo);

    if ($issubsection) {
        $rowbg = '#ffffff';
        $paddingleft = '30px';
        $borderleft = 'border-left: 4px solid #ced4da;';
    } else {
        $rowbg = '#f8f9fa';
        $paddingleft = '20px';
        $borderleft = '';
    }

    $formattedacts = [];
    foreach ($sectionacts as $act) {
        // Format dates for input type datetime-local (YYYY-MM-DDThh:mm) in the user's Moodle timezone.
        $allowfrom = $formatlocaldate($act->allowfromdate);
        $due = $formatlocaldate($act->duedate);
        $cutoff = $formatlocaldate($act->cutoffdate);

        $hasicon = false;
        $ishvp = ($act->modname === 'hvp');
        $safeiconurl = '';
        $iconbg = '#6c757d';
        $iconbglight = '#6c757d26';
        if (!empty($act->iconurl) && preg_match('/^https?:\/\/[^\s"\'()\\\\<>]+$/i', $act->iconurl)) {
            // Determine icon color based on Moodle 4 module categories.
            $modpurposes = [
                // Assessment.
                'assign' => 'assessment', 'quiz' => 'assessment', 'workshop' => 'assessment', 'certificatebeautiful' => 'assessment', 'coursecertificate' => 'assessment',
                // Communication.
                'choice' => 'communication', 'feedback' => 'communication', 'chat' => 'communication', 'bigbluebuttonbn' => 'communication', 'zoom' => 'communication',
                // Content.
                'book' => 'content', 'folder' => 'content', 'label' => 'content', 'page' => 'content', 'qbank' => 'content', 'resource' => 'content', 'url' => 'content', 'emubook' => 'content', 'videotrack' => 'content', 'codeframe' => 'content',
                // Collaboration.
                'data' => 'collaboration', 'database' => 'collaboration', 'forum' => 'collaboration', 'glossary' => 'collaboration', 'wiki' => 'collaboration', 'diary' => 'collaboration',
                // Interactive content.
                'h5pactivity' => 'interactive_content', 'imscp' => 'interactive_content', 'lesson' => 'interactive_content', 'scorm' => 'interactive_content',
                // Administration & Other.
                'attendance' => 'administration', 'lti' => 'other',
                // Custom.
                'hvp' => 'hvp_black',
            ];
            $purposecolors = [
                'assessment' => '#fa0086',
                'communication' => '#fe5701',
                'content' => '#00a5ad',
                'collaboration' => '#6f46f7',
                'interactive_content' => '#3c73b8',
                'hvp_black' => '#212529',
                'administration' => '#5d63f6',
                'other' => '#6c757d',
                'default' => '#6c757d',
            ];
            $purpose = isset($modpurposes[$act->modname]) ? $modpurposes[$act->modname] : 'default';
            $iconbg = $purposecolors[$purpose];
            $iconbglight = $iconbg . '26'; // 15% opacity hex alpha.
            $safeiconurl = $act->iconurl;
            $hasicon = true;
        }

        $displayname = isset($act->modfullname) ? $act->modfullname : ucfirst($act->modname);
        // Explicitly handle H5pactivity just in case the localized string still says H5P activity.
        if (strtolower($displayname) === 'h5pactivity' || strtolower($displayname) === 'h5p activity') {
            $displayname = 'H5p';
        }
        if ($act->modname === 'label') {
            $displayname = 'Label';
        }

        $hasdates = false;
        $allowdisabled = false;
        $cutoffdisabled = false;
        // Dates editable for assign/quiz/forum. Others can be extended later.
        if ($act->modname === 'assign' || $act->modname === 'quiz' || $act->modname === 'forum') {
            $hasdates = true;
            $allowdisabled = ($act->modname === 'forum');
            $cutoffdisabled = ($act->modname === 'quiz' && !$quizsupportsduedate);
        }

        $actrowstyle = $issubsection ? 'background-color: #fcfcfc;' : '';
        $typepadding = $issubsection ? 'padding-left: 30px;' : '';

        $formattedacts[] = [
            'cmid' => $act->cmid,
            'instance' => $act->instance,
            'modname' => $act->modname,
            'hasicon' => $hasicon,
            'ishvp' => $ishvp,
            'iconurl' => $safeiconurl,
            'iconbg' => $iconbg,
            'iconbglight' => $iconbglight,
            'displayname' => $displayname,
            'name' => $act->name,
            'hasdates' => $hasdates,
            'allowdisabled' => $allowdisabled,
            'cutoffdisabled' => $cutoffdisabled,
            'allowfrom' => $allowfrom,
            'due' => $due,
            'cutoff' => $cutoff,
            'actrowstyle' => $actrowstyle,
            'borderleft' => $borderleft,
            'typepadding' => $typepadding,
        ];
    }

    $sectionsdata[] = [
        'secnum' => $secnum,
        'secname' => $secname,
        'issubsection' => $issubsection,
        'rowbg' => $rowbg,
        'paddingleft' => $paddingleft,
        'borderleft' => $borderleft,
        'activities' => $formattedacts,
    ];
}

$templatedata = [
    'iconurl' => $iconurl->out(false),
    'helpicon' => $helpicon,
    'totalactivities' => count($activities),
    'courseid' => $courseid,
    'sections' => $sectionsdata,
];

echo $OUTPUT->render_from_template('local_timeshift/main_view', $templatedata);



echo $OUTPUT->footer();
