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
 * The path to the report file for the quizaccess_proctoring plugin.
 *
 * This constant holds the relative path to the report.php file used by the
 * quiz access rule for proctoring. It is utilized in the plugin to access
 * the report generation functionality.
 *
 * @package    quizaccess_proctoring
 * @copyright  2024 Saylor Academy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/proctoring/lib.php');
require_once($CFG->libdir . '/tablelib.php');

// Parameters.
$courseid = required_param('courseid', PARAM_INT);
$cmid = required_param('cmid', PARAM_INT);
$studentid = optional_param('studentid', null, PARAM_INT);
$searchkey = optional_param('searchKey', null, PARAM_TEXT);
$submittype = optional_param('submitType', null, PARAM_TEXT);
$reportid = optional_param('reportid', null, PARAM_INT);
$logaction = optional_param('logaction', null, PARAM_TEXT);
$riskaction = optional_param('riskaction', null, PARAM_ALPHA);
$holdid = optional_param('holdid', 0, PARAM_INT);
$fpaction = optional_param('fpaction', null, PARAM_ALPHA);
$fpfactorkey = optional_param('factorkey', '', PARAM_ALPHANUMEXT);
$fpid = optional_param('fpid', 0, PARAM_INT);
// Reviewer notes and the attempt-level sign-off, both staff-only decisions taken from this page.
$noteaction = optional_param('noteaction', null, PARAM_ALPHA);
$notetext = optional_param('notetext', '', PARAM_TEXT);
$noteid = optional_param('noteid', 0, PARAM_INT);
$reviewaction = optional_param('reviewaction', null, PARAM_ALPHA);
$signoffid = optional_param('signoffid', 0, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
// Sort and filter parameters (Requirement 13). Sort keys are validated by
// quizaccess_proctoring_report_order_by(); initial filters by quizaccess_proctoring_name_matches_initials().
$sort = optional_param('sort', '', PARAM_ALPHA);
$dir = optional_param('dir', '', PARAM_ALPHA);
$firstnameinitial = optional_param('firstnameinitial', '', PARAM_ALPHA);
$lastnameinitial = optional_param('lastnameinitial', '', PARAM_ALPHA);

$analyzebtn = get_string('analyzbtn', 'quizaccess_proctoring');
$analyzebtnconfirm = get_string('analyzbtnconfirm', 'quizaccess_proctoring');
$searchplaceholder = get_string('report_search_placeholder', 'quizaccess_proctoring');
$searchbuttontext = get_string('report_search_submit', 'quizaccess_proctoring');
$clearbuttontext = get_string('report_search_clear', 'quizaccess_proctoring');


// Context and validation.
$context = context_module::instance($cmid, MUST_EXIST);
require_capability('quizaccess/proctoring:viewreport', $context);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, true, $cm);
$courseid = (int)$course->id;
$cmid = (int)$cm->id;

// Validate the selected report before any note, finding or sign-off can be written.
$selectedreport = null;
if ($studentid !== null && $reportid !== null) {
    $selectedreport = \quizaccess_proctoring\local\report_access::require_report(
        $courseid,
        $cmid,
        (int)$studentid,
        (int)$reportid
    );
}

// Course and quiz data.
$coursedata = $course;
$quiz = $DB->get_record('quiz', ['id' => $cm->instance]);

// URL setup.
$params = [
    'courseid' => $courseid,
    'userid' => $studentid,
    'cmid' => $cmid,
];
// Pagination set.
$perpage = 30;
$offset = $page * $perpage;
$totalrecords = 0;

if ($studentid) {
    $params['studentid'] = $studentid;
}
if ($reportid) {
    $params['reportid'] = $reportid;
}


$url = new moodle_url('/mod/quiz/accessrule/proctoring/report.php', ['courseid' => $courseid, 'cmid' => $cmid]);
$fcmethod = get_config('quizaccess_proctoring', 'fcmethod');

/**
 * Formats stored event JSON for the report table.
 *
 * @param string $eventdetail JSON event detail.
 * @return string Formatted detail.
 */
function quizaccess_proctoring_format_event_detail(string $eventdetail): string {
    $decoded = json_decode($eventdetail, true);
    if (!is_array($decoded)) {
        return substr($eventdetail, 0, 300);
    }

    $parts = [];
    foreach ($decoded as $key => $value) {
        // Why a capture is missing is shown in words, not as a code (CPIT-471).
        if ($key === 'capturemissing' && is_string($value)
                && get_string_manager()->string_exists('capturemissing:' . $value, 'quizaccess_proctoring')) {
            $parts[] = get_string('capturemissing:' . $value, 'quizaccess_proctoring');
            continue;
        }
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value);
        } else if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }
        $parts[] = $key . ': ' . substr((string)$value, 0, 160);
    }

    return implode('; ', $parts);
}

/**
 * One entry of the report's "Not monitored for this attempt" list (CPIT-467).
 *
 * @param string $factorkey Risk factor key.
 * @param string $reason One of the factor_coverage::REASON_* constants.
 * @param string $error What the browser said when its detector could not start (CPIT-484), or ''.
 * @return array Template context with the factor label and why it was not checked.
 */
function quizaccess_proctoring_not_monitored_item(string $factorkey, string $reason, string $error = ''): array {
    $detectorfailed = $reason === \quizaccess_proctoring\local\factor_coverage::REASON_DETECTOR_FAILED;
    return [
        'label' => get_string('riskscore:' . $factorkey, 'quizaccess_proctoring'),
        'reason' => $detectorfailed && $error !== ''
            ? get_string('factorcoverage:detectorfailedwith', 'quizaccess_proctoring', $error)
            : get_string('factorcoverage:' . $reason, 'quizaccess_proctoring'),
    ];
}

/**
 * Finding-card description, stating whether an image backs it up.
 *
 * Some factors are only decided by looking at a picture. Telling a reviewer "the image is the
 * deciding evidence" when no image was stored sends them looking for evidence that does not exist.
 *
 * @param string $factorkey Risk factor key.
 * @param bool $hasimage Whether the finding card shows at least one captured image.
 * @return string Description text.
 */
function quizaccess_proctoring_finding_description(string $factorkey, bool $hasimage): string {
    $desc = get_string('riskfactordesc:' . $factorkey, 'quizaccess_proctoring');
    if (in_array($factorkey, ['aitoolscreenshot', 'aireviewconfirmed', 'phonedetected', 'multiplefaces'], true)) {
        $desc .= ' ' . get_string($hasimage ? 'riskfactorimage:attached' : 'riskfactorimage:none', 'quizaccess_proctoring');
    }
    return $desc;
}

/**
 * The browser and operating system an attempt was taken in, as recorded at its first page load.
 *
 * @param string $browser Browser name and major version, or ''.
 * @param string $os Operating system, or ''.
 * @return string Label, or '' when neither was recorded.
 */
function quizaccess_proctoring_browser_label(string $browser, string $os): string {
    if ($browser !== '' && $os !== '') {
        return get_string('factorcoverage:browseros', 'quizaccess_proctoring', (object)['browser' => $browser, 'os' => $os]);
    }
    return $browser !== '' ? $browser : $os;
}

/**
 * Map a proctoring event type to the risk factor key that scores it.
 *
 * Mirrors the event-to-factor mapping in \quizaccess_proctoring\local\risk_calculator.
 * Recovery events (tab_visible, focus_returned, mouse movement) map to no factor.
 *
 * @param string $eventtype Raw event type.
 * @param string $eventdetail JSON event detail (used to split F12 from other shortcuts).
 * @return string Factor key, or '' when the event is not scored.
 */
function quizaccess_proctoring_event_factor_key(string $eventtype, string $eventdetail): string {
    if ($eventtype === 'shortcut') {
        return quizaccess_proctoring_event_has_shortcut($eventdetail, 'F12') ? 'f12' : 'shortcut';
    }

    return quizaccess_proctoring_event_factor_map()[$eventtype] ?? '';
}

/**
 * Event types scored by each factor, apart from shortcut events, which split by their detail.
 *
 * @return array Event type => factor key.
 */
function quizaccess_proctoring_event_factor_map(): array {
    return [
        'focus_lost' => 'tabactivity',
        'tab_hidden' => 'tabactivity',
        'page_exit' => 'tabactivity',
        'clipboard_copy' => 'clipboard',
        'clipboard_cut' => 'clipboard',
        'clipboard_paste' => 'clipboard',
        'contextmenu' => 'clipboard',
        'screen_marker_missing' => 'screenshare',
        'screen_share_stopped' => 'screenshare',
        'multiple_monitors_detected' => 'multimonitor',
        'possible_ai_tool' => 'aitool',
        'automation_signal' => 'automation',
        'multiple_faces_detected' => 'multiplefaces',
        'face_missing' => 'noface',
        'no_face_detected' => 'noface',
        'phone_detected' => 'phonedetected',
    ];
}

/**
 * Accent color class used for a risk factor's finding card, timeline dot, and legend swatch.
 *
 * @param string $key Risk factor key.
 * @return string CSS class name.
 */
function quizaccess_proctoring_factor_color_class(string $key): string {
    $map = [
        'aitool' => 'red',
        'aitoolscreenshot' => 'red',
        'aireviewconfirmed' => 'red',
        'automation' => 'red',
        'tabactivity' => 'orange',
        'clipboard' => 'purple',
        'f12' => 'purple',
        'shortcut' => 'purple',
        'screenshare' => 'blue',
        'multimonitor' => 'blue',
        'facemismatch' => 'teal',
        'multiplefaces' => 'teal',
        'noface' => 'teal',
        'webcammissing' => 'teal',
        'phonedetected' => 'brown',
        'speed' => 'slate',
    ];

    return 'proctoring-flag-' . ($map[$key] ?? 'slate');
}

// Page setup.
$PAGE->set_url($url);
$PAGE->set_pagelayout('course');
$PAGE->set_title($coursedata->shortname . ': ' . get_string('pluginname', 'quizaccess_proctoring'));
$PAGE->set_heading($coursedata->fullname . ': ' . get_string('pluginname', 'quizaccess_proctoring'));
$PAGE->navbar->add(get_string('quizaccess_proctoring', 'quizaccess_proctoring'), $url);
$PAGE->requires->js_call_amd('quizaccess_proctoring/lightbox2', 'init', [$fcmethod, [
    'analyzebtn' => $analyzebtn,
    'analyzebtnconfirm' => $analyzebtnconfirm,
    'sesskey' => sesskey(),
]]);
$PAGE->requires->css('/mod/quiz/accessrule/proctoring/styles.css');
// Add navbar for studnet report.
if ($studentid != null && $cmid != null && $courseid != null && $reportid != null) {
    $PAGE->navbar->add(get_string('studentreport', 'quizaccess_proctoring') . " - $studentid", $url);
}

// Button logic.
$settingsbtn = has_capability('quizaccess/proctoring:viewreport', $context, $USER->id);
$showclearbutton = ($submittype === 'Search' && !empty($searchkey));

if (!empty($logaction)) {
    if ($logaction !== 'delete' || $studentid === null || $reportid === null) {
        throw new moodle_exception('invalidrequest', 'error');
    }

    require_capability('quizaccess/proctoring:deletecamshots', $context);

    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        throw new moodle_exception('invalidrequest', 'error');
    }
    require_sesskey();

    $report = $DB->get_record('quizaccess_proctoring_logs', ['id' => $reportid], '*', MUST_EXIST);
    if (
        (int)$report->courseid !== (int)$courseid || (int)$report->quizid !== (int)$cmid ||
            (int)$report->userid !== (int)$studentid
    ) {
        throw new moodle_exception('invalidrequest', 'error');
    }

    $deletewhere = 'courseid = :courseid AND quizid = :cmid AND userid = :studentid';
    $deleteparams = [
        'courseid' => $courseid,
        'cmid' => $cmid,
        'studentid' => $studentid,
    ];
    if ((int)$report->status > 0) {
        $deletewhere .= ' AND status = :attemptid';
        $deleteparams['attemptid'] = (int)$report->status;
    } else {
        $deletewhere .= ' AND id = :reportid';
        $deleteparams['reportid'] = (int)$reportid;
    }

    $logids = $DB->get_fieldset_select('quizaccess_proctoring_logs', 'id', $deletewhere, $deleteparams);
    if (!empty($logids)) {
        $logs = $DB->get_records_list('quizaccess_proctoring_logs', 'id', $logids, '', 'id, webcampicture');
        foreach ($logs as $log) {
            quizaccess_proctoring_delete_pluginfile_url((string)$log->webcampicture);
        }

        $events = $DB->get_records_list('quizaccess_proctoring_events', 'reportid', $logids, '', 'id, screenshoturl');
        foreach ($events as $event) {
            quizaccess_proctoring_delete_pluginfile_url((string)$event->screenshoturl);
        }

        // Camshot ids and admin reference-image ids use independent sequences.
        [$faceinsql, $faceparams] = $DB->get_in_or_equal($logids, SQL_PARAMS_NAMED, 'facelog');
        $facewhere = "parentid $faceinsql AND parent_type = :parenttype";
        $faceparams['parenttype'] = 'camshot_image';
        $faceimages = $DB->get_records_select('quizaccess_proctoring_face_images', $facewhere, $faceparams, '', 'id, faceimage');
        foreach ($faceimages as $faceimage) {
            quizaccess_proctoring_delete_pluginfile_url((string)$faceimage->faceimage);
        }

        $DB->delete_records_list('quizaccess_proctoring_fm_warnings', 'reportid', $logids);
        $DB->delete_records_list('quizaccess_proctoring_events', 'reportid', $logids);
        $DB->delete_records_list('quizaccess_proctoring_ai_reviews', 'reportid', $logids);
        $DB->delete_records_select('quizaccess_proctoring_face_images', $facewhere, $faceparams);
        $DB->delete_records_list('quizaccess_proctoring_logs', 'id', $logids);
    }

    redirect(new moodle_url('/mod/quiz/accessrule/proctoring/report.php', [
        'courseid' => $courseid,
        'cmid' => $cmid,
    ]), get_string('settings:deleteallsuccess', 'quizaccess_proctoring'), -11);
}

if ($riskaction === 'release' && $holdid > 0) {
    require_sesskey();
    require_capability('quizaccess/proctoring:reviewriskholds', $context);

    $hold = $DB->get_record('quizaccess_proctoring_risk_holds', ['id' => $holdid], '*', MUST_EXIST);
    if ((int)$hold->courseid !== (int)$courseid || (int)$hold->quizid !== (int)$cmid) {
        throw new moodle_exception('invalidrequest', 'error');
    }

    if (!quizaccess_proctoring_release_risk_hold($holdid, $USER->id)) {
        throw new moodle_exception('invalidrequest', 'error');
    }
    quizaccess_proctoring_return_to_attempt($hold, get_string('riskreview:releasednotice', 'quizaccess_proctoring'));
    redirect(new moodle_url('/mod/quiz/accessrule/proctoring/report.php', [
        'courseid' => $courseid,
        'cmid' => $cmid,
        'studentid' => $studentid ?: $hold->userid,
        'reportid' => $reportid ?: $hold->reportid,
    ]), get_string('riskreview:releasednotice', 'quizaccess_proctoring'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($riskaction === 'confirm' && $holdid > 0) {
    require_sesskey();
    require_capability('quizaccess/proctoring:reviewriskholds', $context);

    $hold = $DB->get_record('quizaccess_proctoring_risk_holds', ['id' => $holdid], '*', MUST_EXIST);
    if ((int)$hold->courseid !== (int)$courseid || (int)$hold->quizid !== (int)$cmid) {
        throw new moodle_exception('invalidrequest', 'error');
    }

    if (!quizaccess_proctoring_confirm_risk_hold($holdid, $USER->id)) {
        throw new moodle_exception('invalidrequest', 'error');
    }
    quizaccess_proctoring_return_to_attempt($hold, get_string('riskreview:confirmednotice', 'quizaccess_proctoring'));

    redirect(new moodle_url('/mod/quiz/accessrule/proctoring/report.php', [
        'courseid' => $courseid,
        'cmid' => $cmid,
        'studentid' => $studentid ?: $hold->userid,
        'reportid' => $reportid ?: $hold->reportid,
    ]), get_string('riskreview:confirmednotice', 'quizaccess_proctoring'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Clear the student's photo ID check on this quiz, so they verify again at their next start
// (CPIT-487): for support and for repeat testing. The checks are kept as they were: they still
// show which earlier attempts were verified (the SIS export reads them). A reset marker makes
// any pass older than it unusable for a new start, and the reset is logged.
if (optional_param('resetidverification', 0, PARAM_BOOL) && $studentid && $reportid) {
    require_sesskey();
    require_capability('quizaccess/proctoring:manageoverrides', $context);
    $backurl = new moodle_url('/mod/quiz/accessrule/proctoring/report.php', [
        'courseid' => $courseid,
        'cmid' => $cmid,
        'studentid' => $studentid,
        'reportid' => $reportid,
    ]);
    $resetreason = trim(optional_param('resetreason', '', PARAM_TEXT));
    if ($resetreason === '') {
        redirect($backurl, get_string('referencereset:reasonrequired', 'quizaccess_proctoring'), null,
            \core\output\notification::NOTIFY_WARNING);
    }
    \quizaccess_proctoring\local\identity_recheck_policy::reset((int)$courseid, (int)$cmid, (int)$studentid);
    \quizaccess_proctoring\event\id_verification_reset::create([
        'context' => $context,
        'relateduserid' => (int)$studentid,
        'other' => ['reason' => \core_text::substr($resetreason, 0, 1000)],
    ])->trigger();
    redirect($backurl, get_string('idvreset:done', 'quizaccess_proctoring'), null,
        \core\output\notification::NOTIFY_SUCCESS);
}

// Reset the student's reference photo, so they take a new one at their next exam (CPIT-476). Staff
// who review proctoring can do this without site administration rights; the reason is logged.
if (optional_param('resetreference', 0, PARAM_BOOL) && $studentid && $reportid) {
    require_sesskey();
    require_capability('quizaccess/proctoring:reviewriskholds', $context);
    $backurl = new moodle_url('/mod/quiz/accessrule/proctoring/report.php', [
        'courseid' => $courseid,
        'cmid' => $cmid,
        'studentid' => $studentid,
        'reportid' => $reportid,
    ]);
    $resetreason = trim(optional_param('resetreason', '', PARAM_TEXT));
    if ($resetreason === '') {
        redirect($backurl, get_string('referencereset:reasonrequired', 'quizaccess_proctoring'), null,
            \core\output\notification::NOTIFY_WARNING);
    }
    $wasreset = \quizaccess_proctoring\local\reference_photo::reset((int)$studentid, $resetreason, $context);
    redirect(
        $backurl,
        get_string($wasreset ? 'referencereset:done' : 'referencereset:busy', 'quizaccess_proctoring'),
        null,
        $wasreset ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING
    );
}

if ($fpaction === 'mark' && $studentid && $reportid && $fpfactorkey !== '') {
    require_sesskey();
    require_capability('quizaccess/proctoring:reviewriskholds', $context);

    if (!array_key_exists($fpfactorkey, \quizaccess_proctoring\local\risk_calculator::FACTOR_DEFAULTS)) {
        throw new moodle_exception('invalidrequest', 'error');
    }

    $fpattemptid = (int)$selectedreport->status;
    $fpwhere = 'courseid = :courseid AND quizid = :cmid AND userid = :studentid
        AND factorkey = :factorkey AND revoked = 0';
    $fpparams = [
        'courseid' => (int)$courseid,
        'cmid' => (int)$cmid,
        'studentid' => (int)$studentid,
        'factorkey' => $fpfactorkey,
    ];
    if ($fpattemptid > 0) {
        $fpwhere .= ' AND attemptid = :attemptid';
        $fpparams['attemptid'] = $fpattemptid;
    } else {
        $fpwhere .= ' AND reportid = :reportid';
        $fpparams['reportid'] = (int)$reportid;
    }
    if (!$DB->record_exists_select('quizaccess_proctoring_finding_reviews', $fpwhere, $fpparams)) {
        $DB->insert_record('quizaccess_proctoring_finding_reviews', (object)[
            'courseid' => (int)$courseid,
            'quizid' => (int)$cmid,
            'userid' => (int)$studentid,
            'attemptid' => $fpattemptid,
            'reportid' => (int)$reportid,
            'factorkey' => $fpfactorkey,
            'verdict' => 'false_positive',
            'reviewerid' => (int)$USER->id,
            'timecreated' => time(),
        ]);
    }

    redirect(new moodle_url('/mod/quiz/accessrule/proctoring/report.php', [
        'courseid' => $courseid,
        'cmid' => $cmid,
        'studentid' => $studentid,
        'reportid' => $reportid,
    ]), get_string('findingreview:marked', 'quizaccess_proctoring'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($fpaction === 'undo' && $fpid > 0) {
    require_sesskey();
    require_capability('quizaccess/proctoring:reviewriskholds', $context);

    $fpmark = $DB->get_record('quizaccess_proctoring_finding_reviews', ['id' => $fpid], '*', MUST_EXIST);
    if ((int)$fpmark->courseid !== (int)$courseid || (int)$fpmark->quizid !== (int)$cmid) {
        throw new moodle_exception('invalidrequest', 'error');
    }

    $fpmark->revoked = 1;
    $fpmark->revokedby = (int)$USER->id;
    $fpmark->timerevoked = time();
    $DB->update_record('quizaccess_proctoring_finding_reviews', $fpmark);

    redirect(new moodle_url('/mod/quiz/accessrule/proctoring/report.php', [
        'courseid' => $courseid,
        'cmid' => $cmid,
        'studentid' => $studentid ?: $fpmark->userid,
        'reportid' => $reportid ?: $fpmark->reportid,
    ]), get_string('findingreview:undone', 'quizaccess_proctoring'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Reviewer notes. Same capability as every other decision on this page, and the note is scoped to
// the attempt the report was opened with, so it follows the attempt rather than the student.
if (($noteaction === 'add' || $noteaction === 'delete') && $studentid && $reportid) {
    require_sesskey();
    require_capability('quizaccess/proctoring:reviewriskholds', $context);

    $noteattemptid = (int)$selectedreport->status;
    $notereturn = new moodle_url('/mod/quiz/accessrule/proctoring/report.php', [
        'courseid' => $courseid,
        'cmid' => $cmid,
        'studentid' => $studentid,
        'reportid' => $reportid,
    ]);

    if ($noteaction === 'add') {
        \quizaccess_proctoring\local\attempt_note::add(
            (int)$courseid,
            (int)$cmid,
            (int)$studentid,
            $noteattemptid,
            (int)$reportid,
            (int)$USER->id,
            $notetext
        );
        redirect(
            $notereturn,
            get_string('notes:added', 'quizaccess_proctoring'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    // Deleting someone else's note needs the override capability on top of the review one: a
    // reviewer retracting their own reasoning is housekeeping, editing a colleague's record is not.
    \quizaccess_proctoring\local\attempt_note::delete(
        $noteid,
        (int)$courseid,
        (int)$cmid,
        (int)$USER->id,
        has_capability('quizaccess/proctoring:manageoverrides', $context, $USER->id)
    );
    redirect(
        $notereturn,
        get_string('notes:deleted', 'quizaccess_proctoring'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Sign a flagged attempt off from the report itself. The site-wide list already offers this; a
// reviewer who has just finished reading the evidence should not have to go back to the list to
// record that they did.
if (($reviewaction === 'signoff' || $reviewaction === 'undosignoff') && $studentid && $reportid) {
    require_sesskey();
    require_capability('quizaccess/proctoring:reviewriskholds', $context);

    $signoffreturn = new moodle_url('/mod/quiz/accessrule/proctoring/report.php', [
        'courseid' => $courseid,
        'cmid' => $cmid,
        'studentid' => $studentid,
        'reportid' => $reportid,
    ]);

    if ($reviewaction === 'signoff') {
        \quizaccess_proctoring\local\attempt_review::record(
            (int)$courseid,
            (int)$cmid,
            (int)$studentid,
            (int)$selectedreport->status,
            (int)$reportid,
            (int)$USER->id
        );
        redirect(
            $signoffreturn,
            get_string('overallreport:signedoffnotice', 'quizaccess_proctoring'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    \quizaccess_proctoring\local\attempt_review::undo($signoffid, (int)$courseid, (int)$cmid, (int)$USER->id);
    redirect(
        $signoffreturn,
        get_string('overallreport:signoffundonenotice', 'quizaccess_proctoring'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// CSV export of the course report (CPIT-475), before any page output. The same query and the
// same row pipeline as the list below, unpaged, so the file always matches the screen.
$download = optional_param('download', '', PARAM_ALPHA);
if ($download === 'csv' && $studentid === null) {
    require_once($CFG->libdir . '/csvlib.class.php');

    // The same search predicate the displayed list applies, so the file matches the screen's
    // filters rather than silently widening to the whole quiz (Codex review).
    $exportsearch = '';
    $exportparams = ['courseid' => $courseid, 'cmid' => $cmid];
    if ($searchkey !== null && $searchkey !== '' && $submittype === 'Search') {
        $exportsearch = ' AND (' . $DB->sql_like('u.firstname', ':firstnamelike', false)
            . ' OR ' . $DB->sql_like('u.lastname', ':lastnamelike', false)
            . ' OR ' . $DB->sql_like('u.email', ':emaillike', false) . ')';
        $exportparams += [
            'firstnamelike' => "%$searchkey%",
            'lastnamelike' => "%$searchkey%",
            'emaillike' => "%$searchkey%",
        ];
    }
    $exportsql = "SELECT DISTINCT e.userid AS studentid,
                         u.firstname AS firstname,
                         u.lastname AS lastname,
                         u.email AS email,
                         pfw.reportid AS warningid,
                         MAX(e.webcampicture) AS webcampicture,
                         MAX(e.id) AS reportid,
                         MAX(e.status) AS status,
                         MAX(e.timemodified) AS timemodified
                    FROM {quizaccess_proctoring_logs} e
              INNER JOIN {user} u ON u.id = e.userid
               LEFT JOIN {quizaccess_proctoring_fm_warnings} pfw ON e.courseid = pfw.courseid
                     AND e.quizid = pfw.quizid AND e.userid = pfw.userid
                   WHERE e.courseid = :courseid AND e.quizid = :cmid{$exportsearch}
                     AND EXISTS (SELECT 1 FROM {quiz_attempts} qa
                          WHERE qa.id = e.status AND qa.userid = e.userid)
                GROUP BY e.userid, u.firstname, u.lastname, u.email, pfw.reportid
                ORDER BY timemodified DESC";
    $exportlist = \quizaccess_proctoring\local\report_list::build(
        $DB->get_records_sql($exportsql, $exportparams),
        [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'quiz' => $quiz,
            'context' => $context,
            'baseurl' => $PAGE->url,
            'islistview' => true,
            'firstnameinitial' => $firstnameinitial,
            'lastnameinitial' => $lastnameinitial,
            'sort' => (string)$sort,
            'dir' => (string)$dir,
            'offset' => 0,
            'perpage' => PHP_INT_MAX,
            // No hold/AI lookups or row actions: the export reads none of them, and unpaged they
            // would cost two queries per student (PR #78 review).
            'skipdetails' => true,
        ]
    );

    $export = new csv_export_writer();
    $export->set_filename(clean_filename('proctoring-report-' . $quiz->name . '-' . date('Ymd-Hi')));
    $export->add_data([
        get_string('report_filter_lastname', 'quizaccess_proctoring'),
        get_string('report_filter_firstname', 'quizaccess_proctoring'),
        get_string('email', 'quizaccess_proctoring'),
        get_string('report:col_started', 'quizaccess_proctoring'),
        get_string('identity_mismatch_label', 'quizaccess_proctoring'),
        get_string('report:col_findings', 'quizaccess_proctoring'),
        get_string('riskscore', 'quizaccess_proctoring'),
        get_string(
            'report:col_grade',
            'quizaccess_proctoring',
            format_float($quiz->grade, $quiz->decimalpoints)
        ),
        get_string('report:col_accountage', 'quizaccess_proctoring'),
    ]);
    foreach ($exportlist['rows'] as $exportrow) {
        $export->add_data([
            (string)($exportrow['lastname'] ?? ''),
            (string)($exportrow['firstname'] ?? ''),
            (string)($exportrow['email'] ?? ''),
            (string)($exportrow['started'] ?? ''),
            (string)($exportrow['identitymismatch'] ?? ''),
            (string)($exportrow['findinglabel'] ?? ''),
            (string)($exportrow['riskscore'] ?? ''),
            (string)($exportrow['scorelabel'] ?? ''),
            (string)($exportrow['accountage'] ?? ''),
        ]);
    }
    $export->download_file();
    die;
}

// The raw record of one attempt as a JSON file, for diagnosing a problem a student ran into.
// Everything in it is already on this report for the same viewer; it names the student by id only.
if ($download === 'debuglog' && $selectedreport) {
    require_once($CFG->libdir . '/filelib.php');
    $debuglog = \quizaccess_proctoring\local\attempt_debug_log::for_attempt(
        $courseid,
        $cmid,
        (int)$studentid,
        (int)$selectedreport->status,
        (int)$reportid
    );
    send_content_uncached(
        json_encode($debuglog, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        \quizaccess_proctoring\local\attempt_debug_log::filename($debuglog)
    );
}

echo $OUTPUT->header();

$backbutton = new moodle_url('/mod/quiz/view.php', ['id' => $cmid]);

// Print report.
if (
    has_capability('quizaccess/proctoring:viewreport', $context, $USER->id) &&
    $cmid != null && $courseid != null
) {
     // Show specific student report.
    if ($studentid != null && $cmid != null && $courseid != null && $reportid != null) {
         // Set backButton.
        $backbutton = new moodle_url(
            '/mod/quiz/accessrule/proctoring/report.php?',
            ['courseid' => $courseid, 'cmid' => $cmid ]
        );
        // Report for this user.
        $sql = "SELECT
                    e.id AS reportid,
                    e.userid AS studentid,
                    e.webcampicture AS webcampicture,
                    e.status AS status,
                    e.timemodified AS timemodified,
                    u.firstname AS firstname,
                    u.lastname AS lastname,
                    u.email AS email,
                    pfw.reportid AS warningid
                FROM
                    {quizaccess_proctoring_logs} e
                INNER JOIN
                    {user} u
                    ON u.id = e.userid
                LEFT JOIN
                    {quizaccess_proctoring_fm_warnings} pfw
                    ON e.courseid = pfw.courseid
                    AND e.quizid = pfw.quizid
                    AND e.userid = pfw.userid
                WHERE
                    e.courseid = :courseid
                    AND e.quizid = :cmid
                    AND u.id = :studentid
                    AND e.id = :reportid ";
    }

    if ($studentid == null && $cmid != null && $courseid != null) {
        // Report for all users.
        $sql = "SELECT DISTINCT
                    e.userid AS studentid,
                    u.firstname AS firstname,
                    u.lastname AS lastname,
                    u.email AS email,
                    pfw.reportid AS warningid,
                    MAX(e.webcampicture) AS webcampicture,
                    MAX(e.id) AS reportid,
                    MAX(e.status) AS status,
                    MAX(e.timemodified) AS timemodified
                FROM
                    {quizaccess_proctoring_logs} e
                INNER JOIN
                    {user} u
                    ON u.id = e.userid
                LEFT JOIN
                    {quizaccess_proctoring_fm_warnings} pfw
                    ON e.courseid = pfw.courseid
                    AND e.quizid = pfw.quizid
                    AND e.userid = pfw.userid
                WHERE
                    e.courseid = :courseid
                    AND e.quizid = :cmid
                    AND EXISTS (SELECT 1 FROM {quiz_attempts} qa
                        WHERE qa.id = e.status AND qa.userid = e.userid)
                GROUP BY
                    e.userid, u.firstname, u.lastname, u.email, pfw.reportid ";
    }

    if ($studentid == null && $cmid != null && $searchkey != null && $submittype == 'clear') {
        // Report for searched users.
        $sql = "SELECT DISTINCT e.userid AS studentid,
                                u.firstname AS firstname,
                                u.lastname AS lastname,
                                u.email AS email,
                                pfw.reportid AS warningid,
                                MAX(e.webcampicture) AS webcampicture,
                                MAX(e.id) AS reportid,
                                MAX(e.status) AS status,
                                MAX(e.timemodified) AS timemodified
                        FROM {quizaccess_proctoring_logs} e
                        INNER JOIN {user} u ON u.id = e.userid
                        LEFT JOIN {quizaccess_proctoring_fm_warnings} pfw ON e.courseid = pfw.courseid
                        AND e.quizid = pfw.quizid
                        AND e.userid = pfw.userid
                        WHERE e.courseid = :courseid
                        AND e.quizid = :quizid
                        AND EXISTS (SELECT 1 FROM {quiz_attempts} qa
                            WHERE qa.id = e.status AND qa.userid = e.userid)
                        GROUP BY e.userid, u.firstname, u.lastname, u.email, pfw.reportid";
    }

    if ($studentid == null && $cmid != null && $searchkey != null && $submittype == 'Search') {
        $sql = "SELECT DISTINCT e.userid AS studentid,
                                u.firstname AS firstname,
                                u.lastname AS lastname,
                                u.email AS email,
                                pfw.reportid AS warningid,
                                MAX(e.webcampicture) AS webcampicture,
                                MAX(e.id) AS reportid,
                                MAX(e.status) AS status,
                                                        MAX(e.timemodified) AS timemodified
                        FROM {quizaccess_proctoring_logs} e
                        INNER JOIN {user} u ON u.id = e.userid
                        LEFT JOIN {quizaccess_proctoring_fm_warnings} pfw
                        ON e.courseid = pfw.courseid
                        AND e.quizid = pfw.quizid
                        AND e.userid = pfw.userid
                        WHERE EXISTS (SELECT 1 FROM {quiz_attempts} qa
                            WHERE qa.id = e.status AND qa.userid = e.userid)
                        AND ((e.courseid = :courseid1 AND e.quizid = :quizid1 AND
                              " . $DB->sql_like('u.firstname', ':firstnamelike', false) . ")
                                OR (e.courseid = :courseid2 AND e.quizid = :quizid2 AND "
                                . $DB->sql_like('u.email', ':emaillike', false) . ")
                                OR (e.courseid = :courseid3 AND e.quizid = :quizid3 AND "
                                . $DB->sql_like('u.lastname', ':lastnamelike', false) . "))
                                GROUP BY e.userid, u.firstname, u.lastname, u.email, pfw.reportid";
    }


    if ($studentid == null && $cmid != null && $searchkey != null && $submittype == 'Search') {
        $params = ['firstnamelike' => "%$searchkey%",
                'lastnamelike' => "%$searchkey%",
                'emaillike' => "%$searchkey%",
                'courseid1' => $courseid,
                'courseid2' => $courseid,
                'courseid3' => $courseid,
                'quizid1' => $cmid,
                'quizid2' => $cmid,
                'quizid3' => $cmid];
    } else {
        $params = [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'studentid' => $studentid,
            'reportid' => $reportid,
        ];
    }

    // Newest first at the SQL level (Requirement 13.1); the selected column sort is applied by
    // report_list, which also cuts the page before scoring anything (CPIT-473).
    $sql .= ' ORDER BY timemodified DESC';

    $islistview = ($studentid == null);
    $buildstart = microtime(true);
    $list = \quizaccess_proctoring\local\report_list::build($DB->get_records_sql($sql, $params), [
        'courseid' => (int)$courseid,
        'cmid' => (int)$cmid,
        'quiz' => $quiz,
        'context' => $context,
        'baseurl' => $PAGE->url,
        'islistview' => $islistview,
        'firstnameinitial' => $firstnameinitial,
        'lastnameinitial' => $lastnameinitial,
        'sort' => (string)$sort,
        'dir' => (string)$dir,
        'offset' => $offset,
        'perpage' => $perpage,
    ]);
    $rows = $list['rows'];
    $totalrecords = $list['total'];
    // A slow build is logged with sizes only, no student data, so it can be found in the server
    // log without anyone having to report it (CPIT-473).
    $buildseconds = microtime(true) - $buildstart;
    if ($buildseconds > 2) {
        error_log(sprintf(
            'quizaccess_proctoring: report for cmid %d built in %.1fs (%d rows, sort "%s")',
            (int)$cmid,
            $buildseconds,
            $totalrecords,
            clean_param((string)$sort, PARAM_ALPHA)
        ));
    }

    // Build column-sort headers and the A–Z initial bars for the list view.
    $sortkey = strtolower(trim($sort));
    $currentdir = (strtolower(trim($dir)) === 'asc') ? 'asc' : 'desc';
    $preserve = ['courseid' => $courseid, 'cmid' => $cmid];
    if ($submittype === 'Search' && !empty($searchkey)) {
        $preserve['searchKey'] = $searchkey;
        $preserve['submitType'] = 'Search';
    }
    if ($firstnameinitial !== '') {
        $preserve['firstnameinitial'] = $firstnameinitial;
    }
    if ($lastnameinitial !== '') {
        $preserve['lastnameinitial'] = $lastnameinitial;
    }

    $makesortheader = function (string $key, string $labelkey, $a = null) use ($url, $preserve, $sortkey, $currentdir) {
        $isactive = ($sortkey === $key);
        // Toggle direction when re-clicking the active column, otherwise start ascending.
        $nextdir = ($isactive && $currentdir === 'asc') ? 'desc' : 'asc';
        $sorturl = new moodle_url($url, $preserve + ['sort' => $key, 'dir' => $nextdir, 'page' => 0]);
        return [
            'label' => get_string($labelkey, 'quizaccess_proctoring', $a),
            'url' => $sorturl->out(false),
            'active' => $isactive,
            'asc' => $isactive && $currentdir === 'asc',
            'desc' => $isactive && $currentdir === 'desc',
        ];
    };

    $sortheaders = [
        // Surname and first name sort separately, as on the grade report: reviewers switch between
        // the two to spot duplicate accounts, and one combined "Users" sort cannot do that.
        'lastname' => $makesortheader('lastname', 'report:col_lastname'),
        'firstname' => $makesortheader('firstname', 'report:col_firstname'),
        'email' => $makesortheader('email', 'email'),
        // The attempt's start, named and formatted as the quiz results report names it (CPIT-475).
        'date' => $makesortheader('date', 'report:col_started'),
        'violations' => $makesortheader('violations', 'report:col_findings'),
        'risk' => $makesortheader('risk', 'riskscore'),
        'score' => $makesortheader(
            'score',
            'report:col_grade',
            format_float($quiz->grade, $quiz->decimalpoints)
        ),
        'accountage' => $makesortheader('accountage', 'report:col_accountage'),
    ];

    // A–Z initial bars (Requirement 13.3): one for first name, one for last name.
    $initialbarparams = ['courseid' => $courseid, 'cmid' => $cmid];
    if ($submittype === 'Search' && !empty($searchkey)) {
        $initialbarparams['searchKey'] = $searchkey;
        $initialbarparams['submitType'] = 'Search';
    }
    if ($sortkey !== '') {
        $initialbarparams['sort'] = $sortkey;
        $initialbarparams['dir'] = $currentdir;
    }

    $makeinitialbar = function (string $param, string $selected, array $otherparam)
 use ($url, $initialbarparams) {
        $items = [];
        // "All" resets this initial while preserving the other one.
        $allparams = $initialbarparams + $otherparam;
        $items[] = [
            'label' => get_string('report_filter_all', 'quizaccess_proctoring'),
            'url' => (new moodle_url($url, $allparams + ['page' => 0]))->out(false),
            'active' => ($selected === ''),
        ];
        foreach (range('A', 'Z') as $letter) {
            $isactive = (strtoupper($selected) === $letter);
            $letterparams = $initialbarparams + $otherparam + [$param => $letter, 'page' => 0];
            $items[] = [
                'label' => $letter,
                'url' => (new moodle_url($url, $letterparams))->out(false),
                'active' => $isactive,
            ];
        }
        return $items;
    };

    $firstinitialother = ($lastnameinitial !== '') ? ['lastnameinitial' => $lastnameinitial] : [];
    $lastinitialother = ($firstnameinitial !== '') ? ['firstnameinitial' => $firstnameinitial] : [];

    $templatecontext = (object)[
        'quizname'        => get_string('eprotroringreports', 'quizaccess_proctoring') . $quiz->name,
        'settingsbtn'     => $settingsbtn,
        'settingspageurl'  => $CFG->wwwroot . '/mod/quiz/accessrule/proctoring/proctoringsummary.php?cmid=' . $cmid,
        'overridesbtn'    => has_capability('quizaccess/proctoring:manageoverrides', $context, $USER->id),
        'overridesurl'    => (new moodle_url(
            '/mod/quiz/accessrule/proctoring/manage_overrides.php',
            ['cmid' => $cmid]
        ))->out(false),
        'proctoringsummary' => get_string('eprotroringreportsdesc', 'quizaccess_proctoring'),
        'url' => $CFG->wwwroot . '/mod/quiz/accessrule/proctoring/report.php',
        'courseid' => $courseid,
        'cmid' => $cmid,
        'searchkey' => ($submittype == "Clear") ? '' : $searchkey,
        'searchplaceholder' => $searchplaceholder,
        'searchbuttontext' => $searchbuttontext,
        'clearbuttontext' => $clearbuttontext,
        'showclearbutton' => $showclearbutton,
        'checkrow' => (!empty($rows)) ? true : false,
        'rows' => $rows,
        'showfilters' => $islistview,
        'sortheaders' => $sortheaders,
        'firstinitialbar' => $makeinitialbar('firstnameinitial', $firstnameinitial, $firstinitialother),
        'lastinitialbar' => $makeinitialbar('lastnameinitial', $lastnameinitial, $lastinitialother),
        'firstinitiallabel' => get_string('report_filter_firstname', 'quizaccess_proctoring'),
        'lastinitiallabel' => get_string('report_filter_lastname', 'quizaccess_proctoring'),
        'backbutton' => preg_replace('/&amp;/', '&', $backbutton),
        'grademax' => format_float($quiz->grade, $quiz->decimalpoints),
        // Carries every active filter ($preserve: the search, the name initials) plus the sort,
        // so the file matches the screen (Codex review).
        'exporturl' => $islistview ? (new moodle_url($url, $preserve + [
            'download' => 'csv',
            'sort' => $sortkey,
            'dir' => $currentdir,
        ]))->out(false) : '',
    ];
    echo $OUTPUT->render_from_template('quizaccess_proctoring/report', $templatecontext);

    // Pagination added.
    $currenturl = new moodle_url(qualified_me());
    // If user search the  specific value.
    if (!empty($searchkey) && empty($submittype)) {
        $currenturl->param('searchKey', $searchkey);
        $currenturl->param('submitType', $submittype);
    }
    $currenturl->param('page', $page);
    $pagingbar = new paging_bar($totalrecords, $page, $perpage, $currenturl);
    echo $OUTPUT->render($pagingbar);
    // Print image results.
    if ($studentid != null && $cmid != null && $courseid != null && $reportid != null) {
        $profileimageurl = quizaccess_proctoring_get_image_url($studentid);
        $redirecturl = new moodle_url('/mod/quiz/accessrule/proctoring/upload_image.php', ['id' => $studentid]);
        $attemptid = (int)$DB->get_field('quizaccess_proctoring_logs', 'status', ['id' => $reportid]);

        $sql = "SELECT e.id AS reportid,
               e.userid AS studentid,
               e.webcampicture AS webcampicture,
               e.status AS status,
               e.timemodified AS timemodified,
               u.firstname AS firstname,
               u.lastname AS lastname,
               u.email AS email,
               e.awsscore,
               e.awsflag
        FROM {quizaccess_proctoring_logs} e
        INNER JOIN {user} u ON u.id = e.userid
        WHERE e.courseid = :courseid
          AND e.quizid = :cmid
          AND u.id = :studentid
          AND e.deletionprogress = :deletionprogress
          AND " . $DB->sql_isnotempty('quizaccess_proctoring_logs', 'e.webcampicture', false, true);
        // Every load of an attempt page also writes an image-less row (the report record of that
        // page), which is not a capture: listing it showed a broken or "no image" capture and
        // counted it as not analysed (CPIT-488).
        $params = [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'studentid' => $studentid,
            'deletionprogress' => 0,
        ];
        if ($attemptid > 0) {
            $sql .= ' AND e.status = :attemptid';
            $params['attemptid'] = $attemptid;
        } else {
            $sql .= ' AND e.id = :reportid';
            $params['reportid'] = $reportid;
        }
        $sqlexecuted = $DB->get_recordset_sql($sql, $params);

        $user = core_user::get_user($studentid);
        $thresholdvalue = (int) quizaccess_proctoring_get_proctoring_settings('threshold');
        $timeformat = get_string('strftimetime', 'langconfig');
        $studentdata = [];
        $capturecounts = ['matched' => 0, 'mismatch' => 0, 'noface' => 0, 'notanalyzed' => 0];
        $lowestscore = null;
        $bestscore = null;
        $bestcaptureurl = '';
        $comparedcaptures = [];
        foreach ($sqlexecuted as $info) {
                $row = [];
                $row['firstname'] = $info->firstname;
                $row['lastname'] = $info->lastname;
                $row['name'] = userdate((int)$info->timemodified);
                $row['image_url'] = $info->webcampicture;
                $row['face_match_status'] = quizaccess_proctoring_get_face_match_status_label(
                    (int)$info->awsflag,
                    (int)$info->awsscore
                );
                $row['img_id'] = 'reportid-' . $info->reportid;
                $row['lightbox_data'] = basename($info->webcampicture, '.png');
                // Bucket every capture for the identity verdict band, the filter pills,
                // and the colored status ring on the capture card.
                $awsflag = (int)$info->awsflag;
                $awsscore = max(0, min(100, (int)$info->awsscore));
            if ($awsflag === 2 && $awsscore >= $thresholdvalue) {
                $statuskey = 'matched';
                $row['badgelabel'] = get_string('reportcaptures:badgematched', 'quizaccess_proctoring', $awsscore);
            } else if ($awsflag === 2) {
                $statuskey = 'mismatch';
                $row['badgelabel'] = get_string('reportcaptures:badgemismatch', 'quizaccess_proctoring', $awsscore);
            } else if ($awsflag === 3) {
                $statuskey = 'noface';
                $row['badgelabel'] = get_string('reportcaptures:badgenoface', 'quizaccess_proctoring');
            } else if ($awsflag === QUIZACCESS_PROCTORING_AWSFLAG_REFERENCE_UNUSABLE) {
                // Never compared: the reference image has no face. Not the student's mismatch.
                $statuskey = 'notanalyzed';
                $row['badgelabel'] = get_string('reportcaptures:badgereferenceunusable', 'quizaccess_proctoring');
            } else {
                $statuskey = 'notanalyzed';
                $row['badgelabel'] = get_string('reportcaptures:badgenotanalyzed', 'quizaccess_proctoring');
            }
                $capturecounts[$statuskey]++;
            if ($awsflag === 2) {
                $lowestscore = ($lowestscore === null) ? $awsscore : min($lowestscore, $awsscore);
                $comparedcaptures[] = [$awsscore, (string)$info->webcampicture];
            }
                $row['statuskey'] = $statuskey;
                $row['timeshort'] = userdate((int)$info->timemodified, $timeformat);
                $studentdata[] = $row;
        }
        // A capture whose image is no longer stored gets a placeholder that says so, instead of a
        // broken image (CPIT-488).
        $missingimages = quizaccess_proctoring_missing_pluginfile_urls(array_column($studentdata, 'image_url'));
        foreach ($studentdata as $index => $capture) {
            if ((string)$capture['image_url'] === '') {
                $studentdata[$index]['imagemissing'] = get_string('reportcaptures:noimage', 'quizaccess_proctoring');
            } else if (isset($missingimages[$capture['image_url']])) {
                $studentdata[$index]['imagemissing'] = get_string('reportcaptures:imagegone', 'quizaccess_proctoring');
            }
        }
        // The verdict band shows the best-matching capture whose image is still stored, never a
        // broken one (PR #58 review).
        foreach ($comparedcaptures as [$score, $url]) {
            if ($url === '' || isset($missingimages[$url])) {
                continue;
            }
            if ($bestscore === null || $score > $bestscore) {
                $bestscore = $score;
                $bestcaptureurl = $url;
            }
        }

        [$neutralsql, $neutralparams] = $DB->get_in_or_equal(
            \quizaccess_proctoring\local\monitoring_coverage::NEUTRAL_EVENTS,
            SQL_PARAMS_NAMED,
            'neutral',
            false
        );
        $eventwhere = 'courseid = :courseid AND quizid = :cmid AND userid = :studentid';
        $eventparams = [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'studentid' => $studentid,
        ] + $neutralparams;
        $eventwhere .= ' AND eventtype ' . $neutralsql;
        if (!empty($attemptid)) {
            $eventwhere .= ' AND attemptid = :attemptid';
            $eventparams['attemptid'] = $attemptid;
        }
        $riskscore = quizaccess_proctoring_calculate_attempt_risk(
            (int)$courseid,
            (int)$cmid,
            (int)$studentid,
            (int)$reportid
        );
        $hold = quizaccess_proctoring_get_risk_hold(
            (int)$courseid,
            (int)$cmid,
            (int)$studentid,
            (int)$riskscore['attemptid'],
            (int)$reportid
        );
        if ($hold) {
            $riskscore['holdstatus'] = quizaccess_proctoring_get_risk_hold_status_label($hold);
            $riskscore['holdactive'] = (int)$hold->status === QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE;
            $riskscore['thresholdlabel'] = get_string('riskreview:thresholdlabel', 'quizaccess_proctoring', $hold->threshold);
            if ($riskscore['holdactive'] && (int)$riskscore['score'] < (int)$hold->threshold) {
                // False-positive review (or a settings change) has pushed the recomputed score
                // below the threshold that created this hold.
                $riskscore['fpholdreleasehint'] = get_string('findingreview:holdreleasehint', 'quizaccess_proctoring');
            }
            $lockout = quizaccess_proctoring_get_active_cheating_lockout(
                (int)$courseid,
                (int)$cmid,
                (int)$studentid,
                time()
            );
            if ($lockout) {
                $riskscore['lockoutuntil'] = get_string(
                    'riskreview:lockoutuntil',
                    'quizaccess_proctoring',
                    userdate((int)$lockout['until'])
                );
            }
            if (
                (int)$hold->status === QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE &&
                    has_capability('quizaccess/proctoring:reviewriskholds', $context, $USER->id)
            ) {
                $riskscore['canreleasehold'] = true;
                $riskscore['releaseurl'] = (new moodle_url('/mod/quiz/accessrule/proctoring/report.php', [
                    'courseid' => $courseid,
                    'cmid' => $cmid,
                    'studentid' => $studentid,
                    'reportid' => $reportid,
                    'riskaction' => 'release',
                    'holdid' => $hold->id,
                    'sesskey' => sesskey(),
                ]))->out(false);
                $riskscore['canconfirmhold'] = true;
                $riskscore['confirmurl'] = (new moodle_url('/mod/quiz/accessrule/proctoring/report.php', [
                    'courseid' => $courseid,
                    'cmid' => $cmid,
                    'studentid' => $studentid,
                    'reportid' => $reportid,
                    'riskaction' => 'confirm',
                    'holdid' => $hold->id,
                    'sesskey' => sesskey(),
                ]))->out(false);
            }
        }

        $aireviewdata = null;
        $aireview = quizaccess_proctoring_get_ai_review(
            (int)$courseid,
            (int)$cmid,
            (int)$studentid,
            (int)$riskscore['attemptid'],
            (int)$reportid
        );
        if ($aireview) {
            $aireviewdata = quizaccess_proctoring_format_ai_review_for_template($aireview);
        }

        // Plain-language session summary (Requirement 15.1): a short, telemetry-free
        // description a reviewer can read without parsing raw event detail.
        $sessionsummary = quizaccess_proctoring_build_session_summary($riskscore, $aireview ?: false);

        $eventrecords = $DB->get_records_select(
            'quizaccess_proctoring_events',
            $eventwhere,
            $eventparams,
            'timemodified DESC',
            'id, eventtype, eventdetail, pagevisibility, currenturl, screenshoturl, timemodified',
            0,
            200
        );
        $eventreviews = [];
        if (!empty($eventrecords)) {
            [$eventsql, $eventsqlparams] = $DB->get_in_or_equal(
                array_keys($eventrecords),
                SQL_PARAMS_NAMED,
                'airevent'
            );
            $reviewrecords = $DB->get_records_select(
                'quizaccess_proctoring_ai_reviews',
                "eventid {$eventsql} AND reviewtype = :reviewtype",
                $eventsqlparams + ['reviewtype' => 'event'],
                'id DESC'
            );
            foreach ($reviewrecords as $reviewrecord) {
                $eventid = (int)$reviewrecord->eventid;
                if (!isset($eventreviews[$eventid])) {
                    $eventreviews[$eventid] = quizaccess_proctoring_format_ai_review_for_template($reviewrecord);
                }
            }
        }
        // Verdict banner, score meter, finding cards, and passed checks for the summary redesign.
        $attemptstart = 0;
        $attemptfinish = 0;
        if ((int)$riskscore['attemptid'] > 0) {
            $attemptrow = $DB->get_record(
                'quiz_attempts',
                ['id' => (int)$riskscore['attemptid']],
                'id, timestart, timefinish'
            );
            if ($attemptrow) {
                $attemptstart = (int)$attemptrow->timestart;
                $attemptfinish = (int)$attemptrow->timefinish;
            }
        }

        $boundaries = \quizaccess_proctoring\local\risk_calculator::get_level_boundaries((int)$cmid);
        $zonedefs = [
            ['zone' => 'low', 'from' => 0, 'to' => $boundaries['moderate'],
                'label' => get_string('riskscore:low', 'quizaccess_proctoring')],
            ['zone' => 'moderate', 'from' => $boundaries['moderate'], 'to' => $boundaries['high'],
                'label' => get_string('riskscore:moderate', 'quizaccess_proctoring')],
            ['zone' => 'high', 'from' => $boundaries['high'], 'to' => $boundaries['critical'],
                'label' => get_string('riskscore:high', 'quizaccess_proctoring')],
            ['zone' => 'critical', 'from' => $boundaries['critical'], 'to' => 100,
                'label' => get_string('riskscore:critical', 'quizaccess_proctoring')],
        ];
        $meterzones = [];
        foreach ($zonedefs as $zonedef) {
            $width = max(0, $zonedef['to'] - $zonedef['from']);
            if ($width <= 0) {
                continue;
            }
            $rangeend = $zonedef['zone'] === 'critical' ? 100 : $zonedef['to'] - 1;
            $meterzones[] = [
                'zoneclass' => $zonedef['zone'],
                'widthpct' => $width,
                'label' => $zonedef['label'] . ' ' . $zonedef['from'] . '–' . $rangeend,
            ];
        }

        // Group scored events chronologically by the factor that scores them, for the finding
        // cards' capture thumbnails and the flag timeline.
        $factorevents = [];
        foreach (array_reverse($eventrecords) as $eventrecord) {
            $factorkey = quizaccess_proctoring_event_factor_key(
                (string)$eventrecord->eventtype,
                (string)$eventrecord->eventdetail
            );
            if ($factorkey !== '') {
                $factorevents[$factorkey][] = $eventrecord;
            }
        }

        $fpmarks = \quizaccess_proctoring\local\risk_calculator::get_false_positive_marks(
            (int)$courseid,
            (int)$cmid,
            (int)$studentid,
            (int)$riskscore['attemptid'],
            (int)$reportid
        );
        $canreviewfindings = has_capability('quizaccess/proctoring:reviewriskholds', $context, $USER->id);
        $fpbaseurlparams = [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'studentid' => $studentid,
            'reportid' => $reportid,
            'sesskey' => sesskey(),
        ];

        // A factor with no evidence only counts as passed when its check actually ran (CPIT-467).
        $factorcoverage = \quizaccess_proctoring\local\factor_coverage::for_attempt(
            (int)$courseid,
            (int)$cmid,
            (int)$studentid,
            (int)$riskscore['attemptid']
        );

        $findings = [];
        $passedchecks = [];
        $notmonitored = [];
        $scoredkeys = [];
        foreach ($riskscore['factors'] as $factor) {
            $factorkey = (string)($factor['key'] ?? '');
            if ($factorkey === '') {
                continue;
            }
            $scoredkeys[] = $factorkey;
            $isfalsepositive = !empty($factor['falsepositive']);
            if (empty($factor['haspoints']) && !$isfalsepositive) {
                if (isset($factorcoverage['reasons'][$factorkey])) {
                    $notmonitored[] = quizaccess_proctoring_not_monitored_item(
                        $factorkey,
                        $factorcoverage['reasons'][$factorkey],
                        $factorcoverage['detectorerrors'][$factorkey] ?? ''
                    );
                } else {
                    $passedchecks[] = ['label' => get_string('riskfactorpassed:' . $factorkey, 'quizaccess_proctoring')];
                }
                continue;
            }
            $captures = [];
            // Screenshot-backed AI-tool evidence is stored as ordinary possible_ai_tool events.
            $eventsource = $factorkey === 'aitoolscreenshot' ? 'aitool' : $factorkey;
            $sourcetypes = array_keys(quizaccess_proctoring_event_factor_map(), $eventsource, true);
            if ($factorkey === 'aireviewconfirmed') {
                // The evidence is the specific captures whose AI review confirmed them (CPIT-483),
                // found through the verdicts rather than any event type.
                [$webcamsql, $webcamparams] = $DB->get_in_or_equal(
                    \quizaccess_proctoring\local\risk_calculator::WEBCAM_FRAME_EVENTS,
                    SQL_PARAMS_NAMED,
                    'airwebcam',
                    false
                );
                $captureevents = $DB->get_records_sql(
                    "SELECT e.id, e.eventtype, e.screenshoturl, e.timemodified
                       FROM {quizaccess_proctoring_events} e
                       JOIN {quizaccess_proctoring_ai_reviews} r ON r.eventid = e.id
                      WHERE e.courseid = :aircourseid AND e.quizid = :aircmid AND e.userid = :airstudentid
                        AND r.reviewtype = :airtype AND r.status = :airstatus AND r.decision = :airdecision
                        AND e.eventtype {$webcamsql}
                        AND COALESCE(e.screenshoturl, '') <> ''"
                        . ((int)$riskscore['attemptid'] > 0 ? ' AND e.attemptid = :airattemptid' : '') . "
                   ORDER BY e.timemodified ASC, e.id ASC",
                    [
                        'aircourseid' => (int)$courseid,
                        'aircmid' => (int)$cmid,
                        'airstudentid' => (int)$studentid,
                        'airtype' => 'event',
                        'airstatus' => QUIZACCESS_PROCTORING_AI_REVIEW_COMPLETE,
                        'airdecision' => 'highly_suspicious',
                    ] + $webcamparams
                        + ((int)$riskscore['attemptid'] > 0 ? ['airattemptid' => (int)$riskscore['attemptid']] : []),
                    0,
                    4
                );
            } else if ($sourcetypes) {
                // Asked for directly rather than taken from the activity feed, which keeps only the
                // newest 200 events: an older screenshot must not read as "no image was captured".
                [$typesql, $typeparams] = $DB->get_in_or_equal($sourcetypes, SQL_PARAMS_NAMED, 'capturetype');
                $captureevents = $DB->get_records_select(
                    'quizaccess_proctoring_events',
                    $eventwhere . ' AND eventtype ' . $typesql . " AND COALESCE(screenshoturl, '') <> ''",
                    $eventparams + $typeparams,
                    'timemodified ASC, id ASC',
                    'id, eventtype, screenshoturl, timemodified',
                    0,
                    4
                );
            } else {
                $captureevents = $factorevents[$eventsource] ?? [];
            }
            foreach ($captureevents as $eventrecord) {
                if (empty($eventrecord->screenshoturl) || count($captures) >= 4) {
                    continue;
                }
                $captures[] = [
                    'url' => $eventrecord->screenshoturl,
                    'time' => userdate((int)$eventrecord->timemodified, $timeformat),
                    'note' => quizaccess_proctoring_get_event_label((string)$eventrecord->eventtype),
                ];
            }
            if ($isfalsepositive) {
                $badge = (int)$factor['count'] === 1
                    ? get_string('findingreview:badgeexcluded_one', 'quizaccess_proctoring')
                    : get_string('findingreview:badgeexcluded', 'quizaccess_proctoring', (int)$factor['count']);
            } else {
                $badge = (int)$factor['count'] === 1
                    ? get_string('verdict:findingbadge_one', 'quizaccess_proctoring', (int)$factor['points'])
                    : get_string('verdict:findingbadge', 'quizaccess_proctoring', (object)[
                        'count' => (int)$factor['count'],
                        'points' => (int)$factor['points'],
                    ]);
            }
            $finding = [
                'title' => $factor['label'],
                'colorclass' => quizaccess_proctoring_factor_color_class($factorkey),
                'badge' => $badge,
                'desc' => quizaccess_proctoring_finding_description($factorkey, !empty($captures)),
                'captures' => $captures,
                'hascaptures' => !empty($captures),
                'points' => (int)($factor['excludedpoints'] ?? $factor['points']),
                'factorkey' => $factorkey,
                'isfalsepositive' => $isfalsepositive,
            ];
            // The speed factor is the one finding whose threshold a reviewer cannot see anywhere on
            // the page, and "unusually fast" invites the question of whether that means a percentile
            // or a clock. State the attempt's own pace next to the configured minimum.
            if ($factorkey === 'speed' && (int)($riskscore['questioncount'] ?? 0) > 0) {
                $finding['evidence'] = get_string(
                    'verdict:speedevidence',
                    'quizaccess_proctoring',
                    (object)[
                        'duration' => $riskscore['durationformatted'],
                        'perquestion' => (int)$riskscore['secondsperquestion'],
                        'questions' => (int)$riskscore['questioncount'],
                        'minimum' => (int)($riskscore['speedfloor'] ?? 0),
                    ]
                );
            }
            if ($isfalsepositive && isset($fpmarks[$factorkey])) {
                $fpmark = $fpmarks[$factorkey];
                $fpreviewer = core_user::get_user((int)$fpmark->reviewerid);
                $finding['fpbyline'] = get_string('findingreview:byline', 'quizaccess_proctoring', (object)[
                    'name' => $fpreviewer ? fullname($fpreviewer) : (string)$fpmark->reviewerid,
                    'date' => userdate((int)$fpmark->timecreated),
                ]);
                if ($canreviewfindings) {
                    $finding['undourl'] = (new moodle_url(
                        '/mod/quiz/accessrule/proctoring/report.php',
                        $fpbaseurlparams + ['fpaction' => 'undo', 'fpid' => (int)$fpmark->id]
                    ))->out(false);
                }
            } else if ($canreviewfindings) {
                $finding['markurl'] = (new moodle_url(
                    '/mod/quiz/accessrule/proctoring/report.php',
                    $fpbaseurlparams + ['fpaction' => 'mark', 'factorkey' => $factorkey]
                ))->out(false);
            }
            $findings[] = $finding;
        }
        usort($findings, static function (array $a, array $b): int {
            return $b['points'] <=> $a['points'];
        });

        // Flag timeline: scored events positioned between attempt start and submission.
        $timelinedots = [];
        $timelinelegend = [];
        $dotkeys = [];
        $timelinespan = $attemptfinish - $attemptstart;
        if ($attemptstart > 0 && $timelinespan > 0) {
            foreach ($findings as $finding) {
                if (!empty($finding['isfalsepositive'])) {
                    continue;
                }
                foreach ($factorevents[$finding['factorkey']] ?? [] as $eventrecord) {
                    if (count($timelinedots) >= 60) {
                        break 2;
                    }
                    $eventtime = (int)$eventrecord->timemodified;
                    if ($eventtime < $attemptstart || $eventtime > $attemptfinish + MINSECS) {
                        continue;
                    }
                    $left = ($eventtime - $attemptstart) / $timelinespan * 100;
                    $timelinedots[] = [
                        'leftpct' => round(min(99, max(1, $left)), 2),
                        'colorclass' => $finding['colorclass'],
                        'label' => quizaccess_proctoring_get_event_label((string)$eventrecord->eventtype)
                            . ' · ' . userdate($eventtime, $timeformat),
                    ];
                    $dotkeys[$finding['factorkey']] = true;
                }
            }
            foreach ($findings as $finding) {
                if (!empty($dotkeys[$finding['factorkey']])) {
                    $timelinelegend[] = ['colorclass' => $finding['colorclass'], 'label' => $finding['title']];
                }
            }
        }

        // Factors absent from the scoring output were switched off (or, for speed, had no duration
        // to judge): not monitored either.
        foreach (array_keys(\quizaccess_proctoring\local\risk_calculator::FACTOR_DEFAULTS) as $factorkey) {
            if (
                $factorkey === 'phonedetected'
                && !in_array($factorkey, $scoredkeys, true)
                && \quizaccess_proctoring\local\risk_calculator::factor_enabled($factorkey, (int)$cmid)
            ) {
                // Scoring leaves the phone factor out whenever the site detector is off now, but what
                // matters is whether the detector ran during this attempt, which coverage records.
                if (isset($factorcoverage['reasons'][$factorkey])) {
                    $notmonitored[] = quizaccess_proctoring_not_monitored_item(
                        $factorkey,
                        $factorcoverage['reasons'][$factorkey],
                        $factorcoverage['detectorerrors'][$factorkey] ?? ''
                    );
                } else {
                    $passedchecks[] = ['label' => get_string('riskfactorpassed:' . $factorkey, 'quizaccess_proctoring')];
                }
                continue;
            }
            if (!in_array($factorkey, $scoredkeys, true)) {
                $notmonitored[] = quizaccess_proctoring_not_monitored_item(
                    $factorkey,
                    in_array($factorkey, \quizaccess_proctoring\local\factor_coverage::FACTORS_WITHOUT_DETECTOR, true)
                        ? \quizaccess_proctoring\local\factor_coverage::REASON_NOT_BUILT
                        : \quizaccess_proctoring\local\factor_coverage::REASON_SETTING_OFF
                );
            }
        }

        $desktopcapturecount = 0;
        foreach ($eventrecords as $eventrecord) {
            if (!empty($eventrecord->screenshoturl)) {
                $desktopcapturecount++;
            }
        }
        $ctalabel = '';
        $ctatab = '';
        if ($desktopcapturecount > 0) {
            $ctalabel = $desktopcapturecount === 1
                ? get_string('verdict:reviewcaptures_one', 'quizaccess_proctoring')
                : get_string('verdict:reviewcaptures', 'quizaccess_proctoring', $desktopcapturecount);
            $ctatab = 'proctoring-report-activity-tab';
        } else if (!empty($studentdata)) {
            $ctalabel = get_string('verdict:viewwebcamcaptures', 'quizaccess_proctoring');
            $ctatab = 'proctoring-report-captures-tab';
        }

        $riskscore['markerleft'] = min(100, max(0, (int)$riskscore['score']));
        $riskscore['meterzones'] = $meterzones;
        $riskscore['verdictheadline'] = $sessionsummary !== ''
            ? $sessionsummary
            : get_string('verdict:noflagsheadline', 'quizaccess_proctoring');
        $riskscore['verdictmeta'] = fullname($user) . ($attemptstart > 0 ? ' · ' . userdate($attemptstart) : '');
        $riskscore['desktopcapturelabel'] = \quizaccess_proctoring\local\desktop_captures::summary(
            (int)$courseid,
            (int)$cmid,
            (int)$studentid,
            (int)$riskscore['attemptid']
        );
        $riskscore['facepauselabel'] = \quizaccess_proctoring\local\face_pauses::summary(
            (int)$courseid,
            (int)$cmid,
            (int)$studentid,
            (int)$riskscore['attemptid']
        );
        // How many pauses counted as the face leaving the frame, and whether they ended the attempt (CPIT-510).
        $riskscore['facestrikelabel'] = \quizaccess_proctoring\local\face_strikes::summary(
            (int)$studentid,
            (int)$riskscore['attemptid']
        );
        // Which checks could run depends on the browser, so say which one the attempt used.
        $browserlabel = quizaccess_proctoring_browser_label($factorcoverage['browser'], $factorcoverage['os']);
        if ($browserlabel !== '') {
            $riskscore['verdictmeta'] .= ' · ' . $browserlabel;
        }
        $riskscore['ctalabel'] = $ctalabel;
        $riskscore['ctatab'] = $ctatab;
        $riskscore['findings'] = $findings;
        $riskscore['hasfindings'] = !empty($findings);
        $activefindingcount = count(array_filter($findings, static function (array $finding): bool {
            return empty($finding['isfalsepositive']);
        }));
        $riskscore['needsreviewlabel'] = $activefindingcount === 1
            ? get_string('verdict:needsreview_one', 'quizaccess_proctoring')
            : get_string('verdict:needsreview', 'quizaccess_proctoring', $activefindingcount);
        $riskscore['hastimeline'] = !empty($timelinedots);
        $riskscore['timelinedots'] = $timelinedots;
        $riskscore['timelinelegend'] = $timelinelegend;
        $riskscore['timelinestartlabel'] = $attemptstart > 0
            ? get_string('verdict:timelinestart', 'quizaccess_proctoring', userdate($attemptstart, $timeformat))
            : '';
        $riskscore['timelineendlabel'] = $attemptfinish > 0
            ? get_string('verdict:timelineend', 'quizaccess_proctoring', userdate($attemptfinish, $timeformat))
            : '';
        $riskscore['passedchecks'] = $passedchecks;
        $riskscore['haspassed'] = !empty($passedchecks);
        $riskscore['passedlabel'] = count($passedchecks) === 1
            ? get_string('verdict:passed_one', 'quizaccess_proctoring')
            : get_string('verdict:passed', 'quizaccess_proctoring', count($passedchecks));
        $riskscore['notmonitored'] = $notmonitored;
        $riskscore['hasnotmonitored'] = !empty($notmonitored);

        // Webcam captures tab: identity verdict band, filter pills, and grid metadata.
        $fcmethodenabled = quizaccess_proctoring_is_facematch_method_enabled($fcmethod);
        $analyzedcount = $capturecounts['matched'] + $capturecounts['mismatch'];
        $notanalyzedcount = $capturecounts['notanalyzed'];
        if ($analyzedcount === 0) {
            $verdictstate = 'pending';
            $comparesymbol = '?';
            $verdictheadline = get_string('reportcaptures:identitypending', 'quizaccess_proctoring');
            $verdictdesc = get_string('reportcaptures:pendingdesc', 'quizaccess_proctoring');
        } else if ($capturecounts['mismatch'] > 0) {
            $verdictstate = 'mismatch';
            $comparesymbol = '≠';
            $verdictheadline = get_string('reportcaptures:identitymismatch', 'quizaccess_proctoring');
            $verdictdesc = get_string('reportcaptures:mismatchdesc', 'quizaccess_proctoring', (object)[
                'mismatched' => $capturecounts['mismatch'],
                'analyzed' => $analyzedcount,
                'lowest' => (int)$lowestscore,
            ]);
        } else {
            $verdictstate = 'confirmed';
            $comparesymbol = '=';
            $verdictheadline = get_string('reportcaptures:identityconfirmed', 'quizaccess_proctoring');
            $verdictdesc = $analyzedcount === 1
                ? get_string('reportcaptures:confirmeddesc_one', 'quizaccess_proctoring', (int)$lowestscore)
                : get_string('reportcaptures:confirmeddesc', 'quizaccess_proctoring', (object)[
                    'analyzed' => $analyzedcount,
                    'lowest' => (int)$lowestscore,
                ]);
        }
        if ($capturecounts['noface'] > 0) {
            $verdictdesc .= ' ' . ($capturecounts['noface'] === 1
                ? get_string('reportcaptures:nofacenote_one', 'quizaccess_proctoring')
                : get_string('reportcaptures:nofacenote', 'quizaccess_proctoring', $capturecounts['noface']));
        }

        $capturefilters = [[
            'key' => 'all',
            'label' => get_string('reportcaptures:filterall', 'quizaccess_proctoring', count($studentdata)),
            'active' => true,
        ]];
        $filterdefs = [
            'matched' => 'reportcaptures:filtermatched',
            'mismatch' => 'reportcaptures:filtermismatch',
            'noface' => 'reportcaptures:filternoface',
            'notanalyzed' => 'reportcaptures:filternotanalyzed',
        ];
        foreach ($filterdefs as $filterkey => $filterstring) {
            if ($capturecounts[$filterkey] > 0) {
                $capturefilters[] = [
                    'key' => $filterkey,
                    'label' => get_string($filterstring, 'quizaccess_proctoring', $capturecounts[$filterkey]),
                    'active' => false,
                ];
            }
        }

        $camshotdelay = (int)quizaccess_proctoring_get_proctoring_settings('autoreconfigurecamshotdelay');
        $capturescontext = [
            'verdictstate' => $verdictstate,
            'verdictheadline' => $verdictheadline,
            'verdictdesc' => $verdictdesc,
            'comparesymbol' => $comparesymbol,
            'bestcaptureurl' => $bestcaptureurl,
            'hasbestcapture' => $bestcaptureurl !== '',
            'filters' => $capturefilters,
            'showfilters' => count($capturefilters) > 2,
            'intervalnote' => $camshotdelay > 0
                ? get_string('reportcaptures:interval', 'quizaccess_proctoring', $camshotdelay)
                : '',
            'legend' => get_string('reportcaptures:legend', 'quizaccess_proctoring'),
            'hasitems' => !empty($studentdata),
            'showanalyze' => $fcmethodenabled && $notanalyzedcount > 0,
            'analyzelabel' => $notanalyzedcount === 1
                ? get_string('reportcaptures:analyzeremaining_one', 'quizaccess_proctoring')
                : get_string('reportcaptures:analyzeremaining', 'quizaccess_proctoring', $notanalyzedcount),
            'analyzenote' => get_string('reportcaptures:analyzenote', 'quizaccess_proctoring'),
            'allanalyzed' => $fcmethodenabled && $notanalyzedcount === 0 && $analyzedcount > 0,
        ];

        // Suspicious activity tab: fold the raw event stream into away-from-exam
        // episodes, standalone flagged events, and collapsed routine noise.
        $grouped = \quizaccess_proctoring\local\activity_grouper::group($eventrecords);
        $rawtimeformat = '%H:%M:%S';
        $makerawrow = static function (stdClass $event) use ($rawtimeformat): array {
            return [
                'time' => userdate((int)$event->timemodified, $rawtimeformat),
                'code' => (string)$event->eventtype,
                'extra' => quizaccess_proctoring_format_event_detail((string)$event->eventdetail),
            ];
        };

        $boundarytypes = array_merge(
            \quizaccess_proctoring\local\activity_grouper::AWAY_START,
            \quizaccess_proctoring\local\activity_grouper::AWAY_END
        );
        $awaycapturecount = 0;
        $activityepisodes = [];
        foreach ($grouped['episodes'] as $episode) {
            $firstevent = $episode['events'][0];
            if ($episode['type'] === 'away') {
                if ($episode['duration'] === null) {
                    $title = get_string('reportactivity:episodeopen', 'quizaccess_proctoring');
                } else {
                    $durationlabel = format_time(max(1, (int)$episode['duration']));
                    $title = $episode['hascapture']
                        ? get_string('reportactivity:episodeawaycapture', 'quizaccess_proctoring', $durationlabel)
                        : get_string('reportactivity:episodeaway', 'quizaccess_proctoring', $durationlabel);
                }
                $includedlabels = [];
                foreach ($episode['events'] as $eventrecord) {
                    if (in_array((string)$eventrecord->eventtype, $boundarytypes, true)) {
                        continue;
                    }
                    $label = quizaccess_proctoring_get_event_label((string)$eventrecord->eventtype);
                    $includedlabels[$label] = ($includedlabels[$label] ?? 0) + 1;
                }
                if (empty($includedlabels)) {
                    $sub = get_string('reportactivity:subquiet', 'quizaccess_proctoring');
                } else {
                    $includedparts = [];
                    foreach ($includedlabels as $label => $labelcount) {
                        $includedparts[] = $labelcount > 1 ? $label . ' ×' . $labelcount : $label;
                    }
                    $sub = get_string('reportactivity:subincludes', 'quizaccess_proctoring', implode(', ', $includedparts));
                }
                if ($episode['hascapture']) {
                    $awaycapturecount++;
                }
            } else {
                $title = quizaccess_proctoring_get_event_label((string)$firstevent->eventtype);
                $sub = quizaccess_proctoring_format_event_detail((string)$firstevent->eventdetail);
            }

            $episodecaptures = [];
            foreach ($episode['captures'] as $capturerecord) {
                $episodecaptures[] = [
                    'url' => (string)$capturerecord->screenshoturl,
                    'note' => quizaccess_proctoring_get_event_label((string)$capturerecord->eventtype),
                    'capturedat' => get_string(
                        'reportactivity:capturedat',
                        'quizaccess_proctoring',
                        userdate((int)$capturerecord->timemodified, $rawtimeformat)
                    ),
                    'aireview' => $eventreviews[(int)$capturerecord->id] ?? null,
                ];
            }

            $activityepisodes[] = [
                'timelabel' => userdate((int)$episode['start'], $timeformat),
                'title' => $title,
                'sub' => $sub,
                'accent' => $episode['hascapture'] ? 'red' : ($episode['type'] === 'away' ? 'orange' : 'slate'),
                'evidencepill' => $episode['hascapture']
                    ? get_string('reportactivity:evidencepill', 'quizaccess_proctoring')
                    : '',
                'hascaptures' => !empty($episodecaptures),
                'captures' => $episodecaptures,
                'raw' => array_map($makerawrow, $episode['events']),
                'rawlabel' => get_string('reportactivity:rawevents', 'quizaccess_proctoring', count($episode['events'])),
                'spanstart' => (int)$episode['start'],
                'spanend' => $episode['type'] === 'away' && $episode['end'] > 0 ? (int)$episode['end'] : 0,
                'isaway' => $episode['type'] === 'away',
                'hascapture' => $episode['hascapture'],
            ];
        }

        $signalcount = count($grouped['episodes']) - $grouped['awaycount'];
        if ($grouped['awaycount'] > 0) {
            $activityheadline = $grouped['awaycount'] === 1
                ? get_string('reportactivity:headline_one', 'quizaccess_proctoring')
                : get_string('reportactivity:headline', 'quizaccess_proctoring', $grouped['awaycount']);
            $activityrollup = get_string('reportactivity:rollup', 'quizaccess_proctoring', (object)[
                'raw' => $grouped['rawcount'],
                'episodes' => $grouped['awaycount'],
                'awaytime' => format_time(max(1, $grouped['awayseconds'])),
            ]);
            if ($awaycapturecount > 0) {
                $activityrollup .= ' ' . ($awaycapturecount === 1
                    ? get_string('reportactivity:rollupcaptures_one', 'quizaccess_proctoring')
                    : get_string('reportactivity:rollupcaptures', 'quizaccess_proctoring', $awaycapturecount));
            }
            if ($signalcount > 0) {
                $activityrollup .= ' ' . ($signalcount === 1
                    ? get_string('reportactivity:rollupother_one', 'quizaccess_proctoring')
                    : get_string('reportactivity:rollupother', 'quizaccess_proctoring', $signalcount));
            }
        } else {
            $activityheadline = get_string('reportactivity:headlinenone', 'quizaccess_proctoring');
            $activityrollup = !empty($grouped['episodes'])
                ? get_string('reportactivity:rollupnone', 'quizaccess_proctoring', $grouped['rawcount'])
                : '';
        }

        // Away episodes (and captures) placed proportionally between attempt start and submission.
        $timelinespans = [];
        if ($attemptstart > 0 && $timelinespan > 0) {
            foreach ($activityepisodes as $episodecontext) {
                if (!$episodecontext['isaway'] && !$episodecontext['hascapture']) {
                    continue;
                }
                $spanstart = $episodecontext['spanstart'];
                if ($spanstart < $attemptstart - MINSECS || $spanstart > $attemptfinish + MINSECS) {
                    continue;
                }
                $spanend = $episodecontext['spanend'] > 0
                    ? $episodecontext['spanend']
                    : ($episodecontext['isaway'] ? $attemptfinish : $spanstart);
                $clampedstart = max($attemptstart, min($spanstart, $attemptfinish));
                $clampedend = max($clampedstart, min($spanend, $attemptfinish));
                $leftpct = min(98, max(0, ($clampedstart - $attemptstart) / $timelinespan * 100));
                $widthpct = max(1.5, ($clampedend - $clampedstart) / $timelinespan * 100);
                $timelinespans[] = [
                    'leftpct' => round($leftpct, 2),
                    'widthpct' => round(min(100 - $leftpct, $widthpct), 2),
                    'colorclass' => $episodecontext['hascapture'] ? 'capture' : 'away',
                    'label' => $episodecontext['title'],
                ];
            }
        }
        $activitylegend = [];
        $legenddefs = ['away' => 'reportactivity:legendaway', 'capture' => 'reportactivity:legendcapture'];
        foreach ($legenddefs as $legendkey => $legendstring) {
            foreach ($timelinespans as $span) {
                if ($span['colorclass'] === $legendkey) {
                    $activitylegend[] = ['colorclass' => $legendkey, 'label' => get_string($legendstring, 'quizaccess_proctoring')];
                    break;
                }
            }
        }

        $routinecount = count($grouped['routine']);
        $activitycontext = [
            'headline' => $activityheadline,
            'rollup' => $activityrollup,
            'hasepisodes' => !empty($activityepisodes),
            'episodes' => $activityepisodes,
            'hastimeline' => !empty($timelinespans),
            'timelinespans' => $timelinespans,
            'timelinelegend' => $activitylegend,
            'timelinestart' => $attemptstart > 0
                ? get_string('verdict:timelinestart', 'quizaccess_proctoring', userdate($attemptstart, $timeformat))
                : '',
            'timelineend' => $attemptfinish > 0
                ? get_string('verdict:timelineend', 'quizaccess_proctoring', userdate($attemptfinish, $timeformat))
                : '',
            'hasroutine' => $routinecount > 0,
            'routineshow' => $routinecount === 1
                ? get_string('reportactivity:routineshow_one', 'quizaccess_proctoring')
                : get_string('reportactivity:routineshow', 'quizaccess_proctoring', $routinecount),
            'routinehide' => get_string('reportactivity:routinehide', 'quizaccess_proctoring'),
            'routinenote' => get_string('reportactivity:routinenote', 'quizaccess_proctoring'),
            'routine' => array_map($makerawrow, $grouped['routine']),
        ];

        // Who has already looked at this attempt, and what they worked out. A sign-off answers the
        // first question and was previously only visible on the site-wide list, so a reviewer
        // opening a report could not tell whether a colleague had been here before them; the notes
        // answer the second, which nothing recorded at all.
        $reportattemptid = (int)($riskscore['attemptid'] ?? 0);
        $reviewkey = \quizaccess_proctoring\local\attempt_review::key(
            (int)$courseid,
            (int)$cmid,
            (int)$studentid,
            $reportattemptid,
            (int)$reportid
        );
        $reviewsignoffs = \quizaccess_proctoring\local\attempt_review::active_for([[
            'courseid' => (int)$courseid,
            'cmid' => (int)$cmid,
            'userid' => (int)$studentid,
            'attemptid' => $reportattemptid,
            'reportid' => (int)$reportid,
        ]]);
        $reviewsignoff = $reviewsignoffs[$reviewkey] ?? null;
        $reviewbaseparams = [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'studentid' => $studentid,
            'reportid' => $reportid,
            'sesskey' => sesskey(),
        ];
        $signoffbyline = '';
        if ($reviewsignoff !== null) {
            $signoffreviewer = core_user::get_user((int)$reviewsignoff->reviewerid);
            $signoffbyline = get_string('overallreport:signedoffby', 'quizaccess_proctoring', (object)[
                'reviewer' => $signoffreviewer
                    ? fullname($signoffreviewer)
                    : get_string('overallreport:unknownuser', 'quizaccess_proctoring'),
                'date' => \quizaccess_proctoring\local\display_time::staff((int)$reviewsignoff->timecreated),
            ]);
        }
        // A hold has release and confirm, which the banner above already offers; the sign-off is
        // the decision available when there is no hold to act on.
        $cansignoff = $canreviewfindings && $reviewsignoff === null && empty($riskscore['holdstatus']);

        $notes = \quizaccess_proctoring\local\attempt_note::for_attempt(
            (int)$courseid,
            (int)$cmid,
            (int)$studentid,
            $reportattemptid,
            (int)$reportid
        );
        $noteauthors = [];
        foreach ($notes as $note) {
            $noteauthors[(int)$note->authorid] = true;
        }
        $noteauthorrecords = !empty($noteauthors)
            ? $DB->get_records_list('user', 'id', array_keys($noteauthors))
            : [];
        $canmanageothernotes = has_capability('quizaccess/proctoring:manageoverrides', $context, $USER->id);
        $notescontext = [];
        foreach ($notes as $note) {
            $author = $noteauthorrecords[(int)$note->authorid] ?? null;
            $notescontext[] = [
                'text' => (string)$note->notetext,
                'byline' => get_string('notes:byline', 'quizaccess_proctoring', (object)[
                    'name' => $author
                        ? fullname($author)
                        : get_string('overallreport:unknownuser', 'quizaccess_proctoring'),
                    'date' => \quizaccess_proctoring\local\display_time::staff((int)$note->timecreated),
                ]),
                'candelete' => $canreviewfindings
                    && ((int)$note->authorid === (int)$USER->id || $canmanageothernotes),
                'deleteurl' => (new moodle_url(
                    '/mod/quiz/accessrule/proctoring/report.php',
                    $reviewbaseparams + ['noteaction' => 'delete', 'noteid' => (int)$note->id]
                ))->out(false),
            ];
        }

        $collaboration = [
            'canreview' => $canreviewfindings,
            'signoffbyline' => $signoffbyline,
            'cansignoff' => $cansignoff,
            'signoffurl' => $cansignoff
                ? (new moodle_url(
                    '/mod/quiz/accessrule/proctoring/report.php',
                    $reviewbaseparams + ['reviewaction' => 'signoff']
                ))->out(false)
                : '',
            'undosignoffurl' => ($reviewsignoff !== null && $canreviewfindings)
                ? (new moodle_url(
                    '/mod/quiz/accessrule/proctoring/report.php',
                    $reviewbaseparams + [
                        'reviewaction' => 'undosignoff',
                        'signoffid' => (int)$reviewsignoff->id,
                    ]
                ))->out(false)
                : '',
            'notes' => $notescontext,
            'hasnotes' => !empty($notescontext),
            'addurl' => (new moodle_url('/mod/quiz/accessrule/proctoring/report.php'))->out(false),
            'courseid' => $courseid,
            'cmid' => $cmid,
            'studentid' => $studentid,
            'reportid' => $reportid,
            'sesskey' => sesskey(),
            'maxlength' => \quizaccess_proctoring\local\attempt_note::MAX_LENGTH,
        ];

        // The ID verification check the student passed (or did not) before the attempt started.
        // Its images and its name-match reasoning were being captured and stored and then shown
        // nowhere, so the one piece of evidence that ties the attempt to a government document was
        // invisible to the person deciding whether to trust it.
        $idverification = null;
        if ($DB->get_manager()->table_exists('quizaccess_proctoring_idv')) {
            $idvconditions = ['courseid' => (int)$courseid, 'quizid' => (int)$cmid, 'userid' => (int)$studentid];
            if ($reportattemptid > 0) {
                // Prefer the check belonging to this attempt; fall back to the student's latest for
                // this exam, since a check taken before an earlier attempt is still the document
                // this student presented.
                $idverification = $DB->get_records(
                    'quizaccess_proctoring_idv',
                    $idvconditions + ['attemptid' => $reportattemptid],
                    'timemodified DESC, id DESC',
                    '*',
                    0,
                    1
                );
                $idverification = $idverification ? reset($idverification) : null;
            }
            if ($idverification === null) {
                $idvlatest = $DB->get_records(
                    'quizaccess_proctoring_idv',
                    $idvconditions,
                    'timemodified DESC, id DESC',
                    '*',
                    0,
                    1
                );
                $idverification = $idvlatest ? reset($idvlatest) : null;
            }
        }

        $idvcontext = null;
        if ($idverification !== null) {
            $idvdecision = \quizaccess_proctoring\local\id_verification_decision::evaluate(
                (int)$idverification->facescore,
                (int)$idverification->namescore
            );
            $idvnamenotchecked = (int)$idverification->namescore >= 100
                && trim((string)($idverification->extractedname ?? '')) === '';
            // The verification service names why it could not compare the name (CPIT-477). The
            // score is then 0 for the decision, but "0" would read as a measured mismatch.
            $idvreason = trim((string)($idverification->namematchreason ?? ''));
            $idvnamenotreadable = in_array($idvreason, ['unreadable', 'script_not_supported'], true);
            $idvreasonkey = 'reportidv:reason:' . str_replace('_', '', $idvreason);
            if ($idvreason !== '' && get_string_manager()->string_exists($idvreasonkey, 'quizaccess_proctoring')) {
                $idvreason = get_string($idvreasonkey, 'quizaccess_proctoring');
            }
            $idvimages = [];
            $idvimagefields = [
                'idimageurl' => 'reportidv:imagefront',
                'idbackimageurl' => 'reportidv:imageback',
                'liveimageurl' => 'reportidv:imagelive',
            ];
            foreach ($idvimagefields as $field => $labelkey) {
                $imageurl = trim((string)($idverification->$field ?? ''));
                if ($imageurl === '') {
                    continue;
                }
                $idvimages[] = [
                    'url' => $imageurl,
                    'label' => get_string($labelkey, 'quizaccess_proctoring'),
                ];
            }

            $idvstatus = (string)$idverification->status;
            // Only the statuses the check itself writes get their own wording; anything else is
            // shown verbatim rather than mislabelled as a pass or a failure.
            $idvstatuslabels = [
                'pending' => 'reportidv:statuspending',
                'pass' => 'reportidv:statuspass',
                'failed' => 'reportidv:statusfailed',
                'retry' => 'reportidv:statusretry',
                'error' => 'reportidv:statuserror',
                'disabled' => 'reportidv:statusdisabled',
            ];
            $idvcontext = [
                'statuslabel' => isset($idvstatuslabels[$idvstatus])
                    ? get_string($idvstatuslabels[$idvstatus], 'quizaccess_proctoring')
                    : $idvstatus,
                'statuskey' => isset($idvstatuslabels[$idvstatus]) ? $idvstatus : 'other',
                'facescore' => (int)$idverification->facescore,
                'namescore' => (int)$idverification->namescore,
                'extractedname' => trim((string)($idverification->extractedname ?? '')),
                'romanizedname' => trim((string)($idverification->romanizedname ?? '')),
                'matchedprofilename' => trim((string)($idverification->matchedprofilename ?? '')),
                'profilename' => trim((string)($idverification->profilename ?? '')),
                'namematchreason' => $idvreason,
                'errormessage' => trim((string)($idverification->errormessage ?? '')),
                'checkedat' => \quizaccess_proctoring\local\display_time::staff((int)$idverification->timemodified),
                // A pass whose name score is under the threshold was either carried by the face
                // match or never able to block in the first place. Without saying which, the row
                // reads as "verified, name 57" and invites the reviewer to wonder what is broken.
                'namecarried' => $idvstatus === 'pass' && $idvdecision['namecarried'],
                'nameadvisory' => $idvdecision['nameadvisory'],
                // The provider skips reading the name when the name check is switched off, and
                // answers with a score of 100 and no name at all. Showing that as "100" would be
                // reporting a perfect match nobody measured, so an unread name says so instead. A
                // real 100 always carries the name it matched, which is what distinguishes them.
                'namenotchecked' => $idvnamenotchecked,
                'namescorelabel' => $idvnamenotchecked
                    ? get_string('reportidv:namenotchecked', 'quizaccess_proctoring')
                    : ($idvnamenotreadable
                        ? get_string('reportidv:namenotreadable', 'quizaccess_proctoring')
                        : (string)(int)$idverification->namescore),
                'images' => $idvimages,
                'hasimages' => !empty($idvimages),
                // A check recorded against another attempt is still worth showing, but the reader
                // has to know it is not this attempt's check.
                'isotherattempt' => $reportattemptid > 0
                    && (int)$idverification->attemptid !== $reportattemptid,
            ];
        }

        $analyzeurl = new moodle_url('/mod/quiz/accessrule/proctoring/analyzeimage.php');
        $userimageurl = quizaccess_proctoring_get_image_url($user->id);
        if (!$userimageurl) {
            $userimageurl = $OUTPUT->image_url('u/f2');
        }
        // Every warning the student saw, with when and for how long (CPIT-481).
        $studentmessages = \quizaccess_proctoring\local\student_messages::for_attempt(
            (int)$courseid,
            (int)$cmid,
            (int)$studentid,
            (int)$riskscore['attemptid']
        );
        // Every hold-decision notification the student was sent about this quiz (CPIT-481).
        $sentnotifications = \quizaccess_proctoring\local\sent_notifications::for_student(
            (int)$cmid,
            (int)$studentid
        );
        $templatecontext = (object)[
            'issiteadmin' => (is_siteadmin() && !$profileimageurl ? true : false),
            'redirecturl' => $redirecturl,
            'data' => $studentdata,
            'userimageurl' => $userimageurl,
            'firstname' => $info->firstname,
            'lastname' => $info->lastname,
            'email' => $info->email,
            'fcmethod' => $fcmethodenabled,
            'analyzeurl' => $analyzeurl->out(false),
            'analyzecourseid' => $courseid,
            'analyzecmid' => $cmid,
            'analyzestudentid' => $studentid,
            'analyzereportid' => $reportid,
            'sesskey' => sesskey(),
            'riskscore' => $riskscore,
            // The attempt's grade and timing, so the reviewer needs no second tab (CPIT-475).
            'attemptsummary' => \quizaccess_proctoring\local\attempt_summary::for_attempt(
                (int)$riskscore['attemptid'],
                $quiz
            ),
            'studentmessages' => $studentmessages,
            'hasstudentmessages' => !empty($studentmessages),
            'sentnotifications' => $sentnotifications,
            'hassentnotifications' => !empty($sentnotifications),
            'sessionsummary' => $sessionsummary,
            'hassessionsummary' => ($sessionsummary !== ''),
            'coverage' => \quizaccess_proctoring\local\monitoring_coverage::for_attempt(
                (int)$courseid,
                (int)$cmid,
                (int)$studentid,
                (int)$riskscore['attemptid']
            ),
            'aireview' => $aireviewdata,
            'captures' => $capturescontext,
            'activity' => $activitycontext,
            'hasevents' => !empty($eventrecords),
            // The unfiltered record of the attempt, with its JSON export.
            'debuglog' => \quizaccess_proctoring\local\attempt_debug_log::template_context(
                \quizaccess_proctoring\local\attempt_debug_log::for_attempt(
                    (int)$courseid,
                    (int)$cmid,
                    (int)$studentid,
                    (int)$attemptid,
                    (int)$reportid
                ),
                (new moodle_url('/mod/quiz/accessrule/proctoring/report.php', [
                    'courseid' => $courseid,
                    'cmid' => $cmid,
                    'studentid' => $studentid,
                    'reportid' => $reportid,
                    'download' => 'debuglog',
                ]))->out(false)
            ),
            'collaboration' => $collaboration,
            'idverification' => $idvcontext,
            'resetidv' => $idvcontext && has_capability('quizaccess/proctoring:manageoverrides', $context) ? [
                'actionurl' => (new moodle_url('/mod/quiz/accessrule/proctoring/report.php'))->out(false),
                'sesskey' => sesskey(),
                'courseid' => (int)$courseid,
                'cmid' => (int)$cmid,
                'studentid' => (int)$studentid,
                'reportid' => (int)$reportid,
            ] : null,
            'resetreference' => $profileimageurl
                && has_capability('quizaccess/proctoring:reviewriskholds', $context) ? [
                'actionurl' => (new moodle_url('/mod/quiz/accessrule/proctoring/report.php'))->out(false),
                'sesskey' => sesskey(),
                'courseid' => (int)$courseid,
                'cmid' => (int)$cmid,
                'studentid' => (int)$studentid,
                'reportid' => (int)$reportid,
            ] : null,
        ];
        echo $OUTPUT->render_from_template('quizaccess_proctoring/studentreport', $templatecontext);
    }
} else {
    echo $OUTPUT->notify(get_string('notpermissionreport', 'quizaccess_proctoring'), 'notifyproblem');
}

echo $OUTPUT->footer();
