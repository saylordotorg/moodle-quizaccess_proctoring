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
 * Library function for the quizaccess_proctoring plugin.
 *
 * @package     quizaccess_proctoring
 * @author      Saylor Academy <saylor.org>
 * @copyright   2024 Saylor Academy
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir . '/filelib.php'); // Required for Moodle's cURL class.

defined('QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE') ||
    define('QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE', 0);
defined('QUIZACCESS_PROCTORING_RISK_HOLD_RELEASED') ||
    define('QUIZACCESS_PROCTORING_RISK_HOLD_RELEASED', 1);
defined('QUIZACCESS_PROCTORING_RISK_HOLD_CONFIRMED') ||
    define('QUIZACCESS_PROCTORING_RISK_HOLD_CONFIRMED', 2);
defined('QUIZACCESS_PROCTORING_RISK_HOLD_AUTO_FAILED') ||
    define('QUIZACCESS_PROCTORING_RISK_HOLD_AUTO_FAILED', 3);
defined('QUIZACCESS_PROCTORING_RISK_ACTION_DISABLED') ||
    define('QUIZACCESS_PROCTORING_RISK_ACTION_DISABLED', 0);
defined('QUIZACCESS_PROCTORING_RISK_ACTION_HOLD') ||
    define('QUIZACCESS_PROCTORING_RISK_ACTION_HOLD', 1);
defined('QUIZACCESS_PROCTORING_RISK_ACTION_AUTO_FAIL') ||
    define('QUIZACCESS_PROCTORING_RISK_ACTION_AUTO_FAIL', 2);
defined('QUIZACCESS_PROCTORING_AI_REVIEW_QUEUED') ||
    define('QUIZACCESS_PROCTORING_AI_REVIEW_QUEUED', 0);
defined('QUIZACCESS_PROCTORING_AI_REVIEW_PROCESSING') ||
    define('QUIZACCESS_PROCTORING_AI_REVIEW_PROCESSING', 1);
defined('QUIZACCESS_PROCTORING_AI_REVIEW_COMPLETE') ||
    define('QUIZACCESS_PROCTORING_AI_REVIEW_COMPLETE', 2);
defined('QUIZACCESS_PROCTORING_AI_REVIEW_FAILED') ||
    define('QUIZACCESS_PROCTORING_AI_REVIEW_FAILED', 3);
defined('QUIZACCESS_PROCTORING_CAP_ADMIN_SETTINGS') ||
    define('QUIZACCESS_PROCTORING_CAP_ADMIN_SETTINGS', 'quizaccess/proctoring:manageadminsettings');
// Face match awsflag: the provider found no face in the student's reference image.
defined('QUIZACCESS_PROCTORING_AWSFLAG_REFERENCE_UNUSABLE') ||
    define('QUIZACCESS_PROCTORING_AWSFLAG_REFERENCE_UNUSABLE', 4);

$token = "";

/**
 * Check whether the current user may administer the site-wide proctoring settings.
 *
 * Site administrators always qualify. Other roles qualify through the plugin's own system-context
 * capability, which lets (for example) a Student Affairs manager tune proctoring without being
 * granted moodle/site:config. Credential fields and the AI review section stay admin-only, so this
 * never grants access to a provider key.
 *
 * @return bool True when the current user may open the proctoring settings pages.
 */
function quizaccess_proctoring_can_manage_admin_settings(): bool {
    if (has_capability('moodle/site:config', context_system::instance())) {
        return true;
    }

    return has_capability(QUIZACCESS_PROCTORING_CAP_ADMIN_SETTINGS, context_system::instance());
}

/**
 * Gets a readable suspicious activity event label.
 *
 * @param string $eventtype Event type.
 * @return string Event label.
 */
function quizaccess_proctoring_get_event_label(string $eventtype): string {
    $key = 'eventtype:' . $eventtype;
    if (get_string_manager()->string_exists($key, 'quizaccess_proctoring')) {
        return get_string($key, 'quizaccess_proctoring');
    }

    return ucfirst(str_replace('_', ' ', $eventtype));
}

/**
 * After a hold decision taken from the quiz attempt-review page, go back to that page (CPIT-475).
 *
 * The panel there links to the report's hold actions with the attempt it was shown on. The return
 * goes only to the review page of the hold's own attempt, so the parameter cannot send the reviewer
 * anywhere else. Does nothing when the decision was not taken from the panel.
 *
 * @param stdClass $hold The decided hold.
 * @param string $notice Message to show after the redirect.
 */
function quizaccess_proctoring_return_to_attempt(stdClass $hold, string $notice): void {
    $returnattempt = optional_param('returnattempt', 0, PARAM_INT);
    if ($returnattempt <= 0 || $returnattempt !== (int)$hold->attemptid) {
        return;
    }
    redirect(
        new moodle_url('/mod/quiz/review.php', ['attempt' => $returnattempt]),
        $notice,
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

/**
 * Whether the phone-detection libraries and model are installed (CPIT-484).
 *
 * Phone detection runs TensorFlow.js COCO-SSD in the browser from files in
 * thirdpartylibs/objectdetect, which the plugin does not ship. Without them the setting has no
 * effect, so the settings page says so instead of failing silently. Every weight shard the model
 * manifest names must be there too: a partial copy would otherwise report ready and then fail to
 * load in the browser (PR #54 review).
 *
 * @param string|null $dir The objectdetect directory; the plugin's own by default.
 * @return bool
 */
function quizaccess_proctoring_phone_detection_ready(?string $dir = null): bool {
    global $CFG;
    $dir = $dir ?? $CFG->dirroot . '/mod/quiz/accessrule/proctoring/thirdpartylibs/objectdetect';
    if (!is_file($dir . '/tf.min.js') || !is_file($dir . '/coco-ssd.min.js') || !is_file($dir . '/model/model.json')) {
        return false;
    }
    $model = json_decode((string)file_get_contents($dir . '/model/model.json'), true);
    $groups = is_array($model) ? ($model['weightsManifest'] ?? null) : null;
    if (!is_array($groups) || !$groups) {
        return false;
    }
    $shards = 0;
    foreach ($groups as $group) {
        foreach ((is_array($group) ? ($group['paths'] ?? []) : []) as $path) {
            $path = (string)$path;
            if ($path === '' || strpos($path, '..') !== false || $path[0] === '/' || strpos($path, '\\') !== false
                    || !is_file($dir . '/model/' . $path)) {
                return false;
            }
            $shards++;
        }
    }
    return $shards > 0;
}

/**
 * Whether the current user may open the cross-course proctoring review pages (CPIT-474).
 *
 * Proctoring administrators may, and so may anyone holding the cross-course review capability at
 * system level or on a course category - a Student Affairs reviewer, without site configuration.
 *
 * @return bool
 */
function quizaccess_proctoring_can_review_across_courses(): bool {
    if (quizaccess_proctoring_can_manage_admin_settings()) {
        return true;
    }
    if (has_capability('quizaccess/proctoring:reviewacrosscourses', context_system::instance())) {
        return true;
    }
    // Any category the capability is held on, visible or not: hiding a category must not lock out
    // the reviewer assigned to it.
    [$categories] = get_user_capability_contexts('quizaccess/proctoring:reviewacrosscourses', true, null, true, '', '', '', '', 1);
    return !empty($categories);
}

/**
 * Whether the current user may open the review pages, remembered for a few minutes in the session.
 *
 * The top navigation asks on every page (CPIT-492), so the capability query runs at most once
 * every few minutes per session. A role change shows within that time; the pages themselves
 * always check the capability afresh.
 *
 * @return bool
 */
function quizaccess_proctoring_can_review_across_courses_cached(): bool {
    global $SESSION, $USER;

    $userid = (int)($USER->id ?? 0);
    $cached = $SESSION->quizaccess_proctoring_canreview ?? null;
    if (is_array($cached) && (int)($cached['userid'] ?? -1) === $userid && (int)($cached['time'] ?? 0) > time() - 300) {
        return !empty($cached['value']);
    }
    $value = quizaccess_proctoring_can_review_across_courses();
    $SESSION->quizaccess_proctoring_canreview = ['userid' => $userid, 'time' => time(), 'value' => $value];
    return $value;
}

/**
 * Link the cross-course review queue from the reviewer's own profile, under Reports (CPIT-474).
 *
 * A Student Affairs reviewer has no site administration menu, so the queue needs a way in.
 *
 * @param \core_user\output\myprofile\tree $tree Profile tree.
 * @param stdClass $user Profile owner.
 * @param bool $iscurrentuser Whether the viewer owns the profile.
 * @param stdClass|null $course Course the profile is viewed in.
 */
function quizaccess_proctoring_myprofile_navigation(\core_user\output\myprofile\tree $tree, $user, $iscurrentuser, $course) {
    if ($iscurrentuser && \quizaccess_proctoring\local\reference_photo::exists((int)$user->id)) {
        // The student's own reference photo, and a way to ask for a new one (CPIT-476).
        $tree->add_node(new \core_user\output\myprofile\node(
            'miscellaneous',
            'quizaccess_proctoring_myphoto',
            get_string('myphoto:title', 'quizaccess_proctoring'),
            null,
            new moodle_url('/mod/quiz/accessrule/proctoring/my_photo.php')
        ));
    }
    if (!$iscurrentuser || !isloggedin() || isguestuser()) {
        return;
    }
    // The settings for capability holders without site administration: core keeps
    // /admin/settings.php?section=modsettingsquizcatproctoring out of their admin tree, so this
    // link - and the direct URL - is how they reach the plugin's own copy of the page.
    if (!is_siteadmin()
            && has_capability(QUIZACCESS_PROCTORING_CAP_ADMIN_SETTINGS, context_system::instance())) {
        $tree->add_node(new \core_user\output\myprofile\node(
            'reports',
            'quizaccess_proctoring_adminsettings',
            get_string('adminsettings:profilelink', 'quizaccess_proctoring'),
            null,
            new moodle_url('/mod/quiz/accessrule/proctoring/adminsettings.php')
        ));
    }
    if (!quizaccess_proctoring_can_review_across_courses()) {
        return;
    }
    $tree->add_node(new \core_user\output\myprofile\node(
        'reports',
        'quizaccess_proctoring_reviewqueue',
        get_string('reviewqueue:profilelink', 'quizaccess_proctoring'),
        null,
        new moodle_url('/mod/quiz/accessrule/proctoring/overall_reports.php', ['view' => 'attempts', 'queue' => 'all'])
    ));
}

/**
 * Require that the current user may administer the site-wide proctoring settings.
 *
 * @return void
 */
function quizaccess_proctoring_require_admin_settings_access(): void {
    if (!quizaccess_proctoring_can_manage_admin_settings()) {
        require_capability(QUIZACCESS_PROCTORING_CAP_ADMIN_SETTINGS, context_system::instance());
    }
}

/**
 * Serves files for the quizaccess proctoring plugin.
 *
 * This function handles the process of serving files that are stored in the file storage for the quizaccess proctoring plugin.
 * It retrieves the requested file based on the file area, item ID, and path, and then sends the file to the user.
 *
 * @param stdClass $course The course object.
 * @param stdClass $cm The course module object.
 * @param context $context The context within which the file is being served.
 * @param string $filearea The name of the file area where the file is stored.
 * @param array $args Extra arguments used to locate the file, including itemid and the path.
 * @param bool $forcedownload Whether or not the file should be forced to download.
 * @param array $options Additional options affecting the file serving.
 *
 * @return bool Returns false if the file cannot be found.
 */
function quizaccess_proctoring_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    $allowedfileareas = [
        'picture',
        'face_image',
        'user_photo',
        'violation_screenshot',
        'id_document',
        'id_back_document',
        'id_live_image',
    ];
    if (!in_array($filearea, $allowedfileareas, true) || empty($args)) {
        return false;
    }

    $itemid = array_shift($args);
    $filename = array_pop($args);
    if (empty($filename) || $filename === '.') {
        return false;
    }

    if (!$args) {
        $filepath = '/';
    } else {
        $filepath = '/' . implode('/', $args) . '/';
    }

    $fs = get_file_storage();

    $file = $fs->get_file($context->id, 'quizaccess_proctoring', $filearea, $itemid, $filepath, $filename);
    if (!$file) {
        return false;
    }

    if (
        $file->is_directory() ||
            !quizaccess_proctoring_can_serve_pluginfile($course, $cm, $context, $filearea, (int)$itemid, $filename, $file)
    ) {
        return false;
    }

    $options = array_merge(['cacheability' => 'private'], $options);
    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Checks whether the current user can access a stored proctoring file.
 *
 * @param stdClass|null $course Course record.
 * @param cm_info|stdClass|null $cm Course module record.
 * @param context $context File context.
 * @param string $filearea Plugin file area.
 * @param int $itemid File item id.
 * @param string $filename Stored filename.
 * @param stored_file $file Stored file.
 * @return bool
 */
function quizaccess_proctoring_can_serve_pluginfile(
    $course,
    $cm,
    $context,
    string $filearea,
    int $itemid,
    string $filename,
    stored_file $file
): bool {
    global $USER;

    if ($context->contextlevel === CONTEXT_MODULE) {
        if (
            empty($course) || empty($cm) ||
                !in_array($filearea, [
                    'picture',
                    'face_image',
                    'violation_screenshot',
                    'id_document',
                    'id_back_document',
                    'id_live_image',
                ], true)
        ) {
            return false;
        }

        require_login($course, true, $cm);

        if (!quizaccess_proctoring_module_file_has_record((int)$course->id, (int)$cm->id, $filearea, $filename)) {
            return false;
        }

        if (has_capability('quizaccess/proctoring:viewreport', $context)) {
            return true;
        }

        return (int)$file->get_userid() === (int)$USER->id;
    }

    if ($context->contextlevel === CONTEXT_SYSTEM) {
        if (!in_array($filearea, ['user_photo', 'face_image'], true)) {
            return false;
        }

        require_login();

        $ownerid = $filearea === 'user_photo' ? $itemid : (int)$file->get_itemid();
        if ($ownerid > 0 && (int)$USER->id === $ownerid) {
            return true;
        }

        // Site administrators, plus the proctoring settings capability that grants access to the
        // users list where these reference photos are displayed.
        if (
            has_capability('moodle/site:config', $context)
            || has_capability(QUIZACCESS_PROCTORING_CAP_ADMIN_SETTINGS, $context)
        ) {
            return true;
        }

        return quizaccess_proctoring_user_has_report_access_for_user($ownerid);
    }

    return false;
}

/**
 * Verifies that a module-context proctoring file is referenced by a plugin record in the same module.
 *
 * @param int $courseid Course ID.
 * @param int $cmid Course module ID.
 * @param string $filearea File area.
 * @param string $filename Filename.
 * @return bool
 */
function quizaccess_proctoring_module_file_has_record(int $courseid, int $cmid, string $filearea, string $filename): bool {
    global $DB;

    $filenameparam = '%' . $DB->sql_like_escape($filename) . '%';

    if ($filearea === 'picture') {
        return $DB->record_exists_select(
            'quizaccess_proctoring_logs',
            "courseid = :courseid AND quizid = :cmid AND " .
                $DB->sql_like('webcampicture', ':filename', false),
            ['courseid' => $courseid, 'cmid' => $cmid, 'filename' => $filenameparam]
        );
    }

    if ($filearea === 'violation_screenshot') {
        return $DB->record_exists_select(
            'quizaccess_proctoring_events',
            "courseid = :courseid AND quizid = :cmid AND " .
                $DB->sql_like('screenshoturl', ':filename', false),
            ['courseid' => $courseid, 'cmid' => $cmid, 'filename' => $filenameparam]
        );
    }

    if ($filearea === 'face_image') {
        $sql = "SELECT fi.id
                  FROM {quizaccess_proctoring_face_images} fi
                  JOIN {quizaccess_proctoring_logs} l ON l.id = fi.parentid
                 WHERE l.courseid = :courseid
                   AND l.quizid = :cmid
                   AND " . $DB->sql_like('fi.faceimage', ':filename', false);

        return $DB->record_exists_sql($sql, [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'filename' => $filenameparam,
        ]);
    }

    if (in_array($filearea, ['id_document', 'id_back_document', 'id_live_image'], true)) {
        $fields = [
            'id_document' => 'idimageurl',
            'id_back_document' => 'idbackimageurl',
            'id_live_image' => 'liveimageurl',
        ];
        $field = $fields[$filearea];

        return $DB->record_exists_select(
            'quizaccess_proctoring_idv',
            "courseid = :courseid AND quizid = :cmid AND " . $DB->sql_like($field, ':filename', false),
            ['courseid' => $courseid, 'cmid' => $cmid, 'filename' => $filenameparam]
        );
    }

    return false;
}

/**
 * Checks whether the current user can view any proctoring report for a target user.
 *
 * This is used for system-context reference images because those files do not carry a module context in the URL.
 *
 * @param int $targetuserid Target user ID.
 * @return bool
 */
function quizaccess_proctoring_user_has_report_access_for_user(int $targetuserid): bool {
    global $DB;

    if ($targetuserid <= 0) {
        return false;
    }

    $recordset = $DB->get_recordset('quizaccess_proctoring_logs', ['userid' => $targetuserid], '', 'DISTINCT quizid');
    foreach ($recordset as $record) {
        try {
            $context = context_module::instance((int)$record->quizid, IGNORE_MISSING);
            if ($context && has_capability('quizaccess/proctoring:viewreport', $context)) {
                $recordset->close();
                return true;
            }
        } catch (Throwable $e) {
            continue;
        }
    }
    $recordset->close();

    return false;
}

/**
 * Checks whether a user has a passed ID verification for a quiz module.
 *
 * @param int $courseid Course ID.
 * @param int $cmid Quiz course module ID.
 * @param int $userid User ID.
 * @param int $attemptid Existing attempt, or zero for a new attempt.
 * @return bool True when a passed check satisfies the current reuse policy.
 */
function quizaccess_proctoring_user_has_passed_id_verification(
    int $courseid,
    int $cmid,
    int $userid,
    int $attemptid = 0
): bool {
    return \quizaccess_proctoring\local\identity_recheck_policy::status($courseid, $cmid, $userid, $attemptid)['passed'];
}

/**
 * Record a completed server-side face preflight step in this user's session.
 *
 * @param int $cmid Quiz course module ID.
 */
function quizaccess_proctoring_set_face_preflight_passed(int $cmid): void {
    global $DB, $SESSION, $USER;

    $SESSION->quizaccess_proctoring_facechecks[$cmid] = [
        'userid' => (int)$USER->id,
        'timecreated' => time(),
        // The reference photo the pass was checked against: a reset by staff deletes it, and the
        // pass must not outlive it (CPIT-476 review).
        'referenceid' => (int)$DB->get_field('quizaccess_proctoring_user_images', 'id', ['user_id' => (int)$USER->id]),
    ];
}

/**
 * Forget a previous face check when retrying or consuming a preflight result.
 *
 * @param int $cmid Quiz course module ID.
 */
function quizaccess_proctoring_clear_face_preflight(int $cmid): void {
    global $SESSION;

    unset($SESSION->quizaccess_proctoring_facechecks[$cmid]);
}

/**
 * Require fresh face-check evidence for the current user, session and quiz.
 *
 * @param int $cmid Quiz course module ID.
 * @return bool Whether a successful check was recorded in the last ten minutes.
 */
function quizaccess_proctoring_has_face_preflight_passed(int $cmid): bool {
    global $DB, $SESSION, $USER;

    $check = $SESSION->quizaccess_proctoring_facechecks[$cmid] ?? [];
    $created = (int)($check['timecreated'] ?? 0);
    if (!($cmid > 0 && !empty($USER->id) && (int)($check['userid'] ?? 0) === (int)$USER->id &&
            $created <= time() && $created >= time() - 10 * MINSECS)) {
        return false;
    }
    $referenceid = (int)($check['referenceid'] ?? 0);
    return $referenceid <= 0 || $DB->record_exists('quizaccess_proctoring_user_images', ['id' => $referenceid]);
}

/**
 * Loads bytes for a pluginfile URL directly from Moodle file storage when possible.
 *
 * @param string $url Pluginfile URL.
 * @return string|false File bytes, or false when the URL is not a pluginfile URL for this plugin.
 */
function quizaccess_proctoring_pluginfile_url_to_bytes(string $url) {
    $file = quizaccess_proctoring_stored_file_from_pluginfile_url($url);
    if (!$file || $file->is_directory()) {
        return false;
    }

    return $file->get_content();
}

/**
 * Deletes a stored pluginfile URL when it belongs to this plugin.
 *
 * @param string $url Pluginfile URL.
 */
function quizaccess_proctoring_delete_pluginfile_url(string $url): void {
    $file = quizaccess_proctoring_stored_file_from_pluginfile_url($url);
    if ($file && !$file->is_directory()) {
        $file->delete();
    }
}

/**
 * Resolves a quizaccess_proctoring pluginfile URL to a stored_file.
 *
 * @param string $url Pluginfile URL.
 * @return stored_file|null Stored file, or null when it cannot be resolved.
 */
function quizaccess_proctoring_stored_file_from_pluginfile_url(string $url): ?stored_file {
    $location = quizaccess_proctoring_parse_pluginfile_url($url);
    if ($location === null) {
        return null;
    }
    $fs = get_file_storage();
    $file = $fs->get_file(...array_values($location));

    return $file ?: null;
}

/**
 * Which of these plugin file URLs no longer have a stored file (CPIT-488), in one query.
 *
 * @param string[] $urls Pluginfile URLs.
 * @return array<string, true> The missing ones, keyed by URL. A URL that is not one of this
 *     plugin's file URLs is not reported missing: it cannot be checked.
 */
function quizaccess_proctoring_missing_pluginfile_urls(array $urls): array {
    global $DB;

    $hashes = [];
    foreach (array_unique($urls) as $url) {
        $location = quizaccess_proctoring_parse_pluginfile_url((string)$url);
        if ($location !== null) {
            $hashes[file_storage::get_pathname_hash(...array_values($location))] = (string)$url;
        }
    }
    $found = [];
    foreach (array_chunk(array_keys($hashes), 500) as $chunk) {
        [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'pnh');
        foreach ($DB->get_fieldset_select('files', 'pathnamehash', "pathnamehash {$insql}", $params) as $hash) {
            $found[$hash] = true;
        }
    }
    $missing = [];
    foreach ($hashes as $hash => $url) {
        if (!isset($found[$hash])) {
            $missing[$url] = true;
        }
    }
    return $missing;
}

/**
 * Where a plugin file URL points: context, component, area, item, path and name.
 *
 * @param string $url Pluginfile URL.
 * @return array|null [contextid, component, filearea, itemid, filepath, filename], or null.
 */
function quizaccess_proctoring_parse_pluginfile_url(string $url): ?array {
    $parts = parse_url(str_replace('&amp;', '&', $url));
    if (empty($parts['path'])) {
        return null;
    }

    $queryparams = [];
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $queryparams);
    }

    $fileargument = '';
    if (!empty($queryparams['file'])) {
        $fileargument = $queryparams['file'];
    } else {
        $marker = '/pluginfile.php/';
        $position = strpos($parts['path'], $marker);
        if ($position === false) {
            return null;
        }
        $fileargument = substr($parts['path'], $position + strlen($marker));
    }

    $segments = array_values(array_filter(explode('/', trim($fileargument, '/')), 'strlen'));
    if (count($segments) < 5) {
        return null;
    }

    $contextid = (int)array_shift($segments);
    $component = rawurldecode((string)array_shift($segments));
    $filearea = rawurldecode((string)array_shift($segments));
    $itemid = (int)array_shift($segments);
    $filename = rawurldecode((string)array_pop($segments));
    $filepath = empty($segments) ? '/' : '/' . implode('/', array_map('rawurldecode', $segments)) . '/';

    if ($component !== 'quizaccess_proctoring' || $contextid <= 0 || $itemid < 0 || $filename === '') {
        return null;
    }

    return [
        'contextid' => $contextid,
        'component' => $component,
        'filearea' => $filearea,
        'itemid' => $itemid,
        'filepath' => $filepath,
        'filename' => $filename,
    ];
}

/**
 * Returns the image URL of a specific user from the quizaccess proctoring plugin.
 *
 * This function retrieves the image associated with a specific user by searching the `user_photo`
 * file area within the context of the system.
 * It then constructs and returns the image URL for that user, if the image exists.
 *
 * @param int $userid The user ID for which the image URL is to be fetched.
 *
 * @return string|false The image URL if the image is found, or false if no image is found.
 */
function quizaccess_proctoring_get_image_url($userid) {
    $context = context_system::instance();
    $fs = get_file_storage();

    // Only this student's item: reading the whole area loaded every student's reference photo
    // record for each lookup, once per row on the users list (CPIT-473).
    $files = $fs->get_area_files(
        $context->id,
        'quizaccess_proctoring',
        'user_photo',
        (int)$userid,
        'itemid, filepath, filename',
        false
    );
    if ($files) {
        foreach ($files as $file) {
            if ($file->get_filename() != '.') {
                $fileurl = moodle_url::make_pluginfile_url(
                    $file->get_contextid(),
                    $file->get_component(),
                    $file->get_filearea(),
                    $file->get_itemid(),
                    $file->get_filepath(),
                    $file->get_filename(),
                    true
                );
                return $fileurl->out(false); // Properly formatted URL without trailing slash.
            }
        }
    }

    return false;
}


/**
 * Serialise changes to one student's reference photo.
 *
 * A staff upload and the precheck's retirement of an unusable self-registered photo each write
 * the photo file and the user_images row in several steps. Interleaved, the retirement could
 * delete a row the staff upload is about to mark as staff-owned. Both take this lock first.
 *
 * @param int $userid Student whose reference photo is being changed.
 * @return \core\lock\lock|false The lock, or false when it could not be obtained in time.
 */
function quizaccess_proctoring_get_reference_lock(int $userid) {
    $factory = \core\lock\lock_config::get_lock_factory('quizaccess_proctoring_reference');
    return $factory->get_lock('user' . $userid, 10);
}

/**
 * Remove a student's self-registered reference photo; the caller holds the student's reference lock.
 *
 * Nothing is removed unless the stored reference is still exactly the file that was checked, and
 * the deletes are bound to that file object and the rows by id: a replacement registered in
 * between has a new file and new rows that none of these deletes can reach. A staff upload in
 * between updates the same row in place, so the row is deleted only while it is still
 * self-registered, in a single conditional delete, and nothing else is touched if it survives.
 *
 * With $requireunused, the row is also deleted only while no attempt has used the photo, in the
 * same conditional delete: an attempt starting meanwhile marks it used, and the photo stays.
 *
 * @param int $userid Student whose reference photo to remove.
 * @param string $checkedurl Pluginfile URL of the reference that was checked.
 * @param bool $requireunused Remove the photo only while no attempt has used it.
 * @return bool True when the reference was removed.
 */
function quizaccess_proctoring_retire_self_registered_reference(
    int $userid,
    string $checkedurl,
    bool $requireunused = false
): bool {
    global $DB;

    $record = $DB->get_record('quizaccess_proctoring_user_images', ['user_id' => $userid]);
    if (!$record || (int)$record->photo_draft_id !== 0) {
        return false;
    }
    $conditions = ['id' => $record->id, 'photo_draft_id' => 0];
    if ($requireunused) {
        $conditions['timeused'] = 0;
    }
    $checked = quizaccess_proctoring_stored_file_from_pluginfile_url($checkedurl);
    $currenturl = quizaccess_proctoring_get_image_url($userid);
    $current = $currenturl ? quizaccess_proctoring_stored_file_from_pluginfile_url($currenturl) : null;
    if (!$checked || !$current || (int)$checked->get_id() !== (int)$current->get_id()) {
        return false;
    }

    $DB->delete_records('quizaccess_proctoring_user_images', $conditions);
    if ($DB->record_exists('quizaccess_proctoring_user_images', ['id' => $record->id])) {
        return false;
    }

    $faceconditions = ['parentid' => $record->id, 'parent_type' => 'admin_image'];
    foreach ($DB->get_records('quizaccess_proctoring_face_images', $faceconditions) as $face) {
        quizaccess_proctoring_delete_pluginfile_url((string)$face->faceimage);
    }
    $DB->delete_records('quizaccess_proctoring_face_images', $faceconditions);
    $checked->delete();
    return true;
}

/**
 * Returns the image file of a specific user.
 *
 * This function retrieves the image file associated with a specific user by searching the `user_photo` file area
 * in the `quizaccess_proctoring` context. If an image is found, it also deletes the corresponding records from
 * the `quizaccess_proctoring_user_images` and `quizaccess_proctoring_face_images` tables, ensuring that the
 * image is removed from the database and the related image records are cleaned up.
 *
 * @param int $userid The user ID for which the image file is to be fetched.
 *
 * @return mixed The image file object if the image is found, or false if no image is found for the user.
 */
function quizaccess_proctoring_get_image_file($userid) {
    global $DB;
    $context = context_system::instance();

    $fs = get_file_storage();
    $files = $fs->get_area_files(
        $context->id,
        'quizaccess_proctoring',
        'user_photo',
        (int)$userid,
        'itemid, filepath, filename',
        false
    );
    if ($files) {
        foreach ($files as $file) {
            if ($file->get_filename() != '.') {
                // Get the record ID from the database.
                $recordid = $DB->get_field('quizaccess_proctoring_user_images', 'id', ['user_id' => $userid]);

                // Delete the record from the database.
                $DB->delete_records('quizaccess_proctoring_user_images', ['user_id' => $userid]);

                // Delete associated row from proctoring_face_images table.
                if ($recordid) {
                    $conditions = ['parentid' => $recordid, 'parent_type' => 'admin_image'];
                    foreach ($DB->get_records('quizaccess_proctoring_face_images', $conditions) as $face) {
                        quizaccess_proctoring_delete_pluginfile_url((string)$face->faceimage);
                    }
                    $DB->delete_records('quizaccess_proctoring_face_images', $conditions);
                }

                return $file;
            }
        }
    }
    return false;
}


/**
 * Updates match result.
 *
 * This function updates the match result for a specific report in the `quizaccess_proctoring_logs` table.
 * It takes the report ID, the similarity match result, and an AWS flag indicating the status of the analyzed images.
 * The match result (similarity) is stored as an integer score, and the AWS flag indicates the result of the analysis.
 *
 * @param int $rowid The report ID (`rowid`) of the record to be updated.
 * @param string $matchresult The similarity score, which will be converted to an integer.
 * @param int $awsflag Flag indicating the status of the analyzed images (1/2/3/4/101).
 *
 * @return void This function does not return any value.
 */
function quizaccess_proctoring_update_match_result($rowid, $matchresult, $awsflag) {
    global $DB;
    $score = (int)$matchresult;

    // Prepare the record with fields to be updated.
    $record = new stdClass();
    $record->id = $rowid;
    $record->awsflag = $awsflag;
    $record->awsscore = $score;

    // Update the record using Moodle's update_record method.
    $DB->update_record('quizaccess_proctoring_logs', $record);
}

/**
 * Get a human-readable face match status for a proctoring log row.
 *
 * @param int $awsflag Face match processing flag.
 * @param int $awsscore Stored face match score.
 * @return string Localized status label.
 */
function quizaccess_proctoring_get_face_match_status_label(int $awsflag, int $awsscore): string {
    switch ($awsflag) {
        case 2:
            return get_string('facematchstatus:score', 'quizaccess_proctoring', max(0, min(100, $awsscore)));
        case 3:
            return get_string('facematchstatus:noface', 'quizaccess_proctoring');
        case QUIZACCESS_PROCTORING_AWSFLAG_REFERENCE_UNUSABLE:
            return get_string('facematchstatus:referenceunusable', 'quizaccess_proctoring');
        case 101:
            return get_string('facematchstatus:apierror', 'quizaccess_proctoring');
        case 1:
            return get_string('facematchstatus:processing', 'quizaccess_proctoring');
        case 0:
        default:
            return get_string('facematchstatus:notchecked', 'quizaccess_proctoring');
    }
}

/**
 * Get a Bootstrap badge class for a proctoring log face match status.
 *
 * @param int $awsflag Face match processing flag.
 * @param int $awsscore Stored face match score.
 * @param int $threshold Configured match threshold.
 * @return string Badge CSS classes.
 */
function quizaccess_proctoring_get_face_match_status_class(int $awsflag, int $awsscore, int $threshold): string {
    if ($awsflag === 2) {
        return $awsscore >= $threshold ? 'badge badge-success' : 'badge badge-danger';
    }
    if ($awsflag === 3 || $awsflag === QUIZACCESS_PROCTORING_AWSFLAG_REFERENCE_UNUSABLE) {
        return 'badge badge-warning';
    }
    if ($awsflag === 101) {
        return 'badge badge-danger';
    }
    if ($awsflag === 1) {
        return 'badge badge-info';
    }

    return 'badge badge-secondary';
}

/**
 * Determines whether an event detail JSON contains a specific shortcut.
 *
 * @param string $eventdetail JSON event detail.
 * @param string $shortcut Shortcut text to match.
 * @return bool True when the shortcut matches.
 */
function quizaccess_proctoring_event_has_shortcut(string $eventdetail, string $shortcut): bool {
    return \quizaccess_proctoring\local\risk_calculator::event_has_shortcut($eventdetail, $shortcut);
}

/**
 * Count attempt events for one or more event types.
 *
 * @param string $eventwhere Base event WHERE clause.
 * @param array $eventparams Base event query params.
 * @param array $eventtypes Event types to count.
 * @param bool $requirescreenshot True to only count events with a desktop screenshot.
 * @return int Number of matching events.
 */
function quizaccess_proctoring_count_risk_events(
    string $eventwhere,
    array $eventparams,
    array $eventtypes,
    bool $requirescreenshot = false
): int {
    return \quizaccess_proctoring\local\risk_calculator::count_events(
        $eventwhere,
        $eventparams,
        $eventtypes,
        $requirescreenshot
    );
}

/**
 * Count shortcut events matching the requested shortcut.
 *
 * @param string $eventwhere Base event WHERE clause.
 * @param array $eventparams Base event query params.
 * @param string $shortcut Shortcut to match.
 * @return int Number of matching shortcut events.
 */
function quizaccess_proctoring_count_risk_shortcuts(string $eventwhere, array $eventparams, string $shortcut): int {
    return \quizaccess_proctoring\local\risk_calculator::count_shortcuts($eventwhere, $eventparams, $shortcut);
}

/**
 * Build one risk factor for the risk score details table.
 *
 * @param string $label Factor label.
 * @param int $count Evidence count.
 * @param int $pointsperevent Points for each event.
 * @param int $maxpoints Maximum points this factor can add.
 * @return array Factor data.
 */
function quizaccess_proctoring_build_risk_factor(
    string $label,
    int $count,
    int $pointsperevent,
    int $maxpoints
): array {
    return \quizaccess_proctoring\local\risk_calculator::build_factor($label, $count, $pointsperevent, $maxpoints);
}

/**
 * Get risk-level presentation details for a score.
 *
 * @param int $score Score from 0 to 100.
 * @param int $cmid Quiz course-module id, whose proctoring profile may move the levels; 0 for the site.
 * @return array Risk-level template data.
 */
function quizaccess_proctoring_get_risk_level(int $score, int $cmid = 0): array {
    return \quizaccess_proctoring\local\risk_calculator::get_level($score, $cmid);
}

/**
 * Calculate a proctoring risk score for one quiz attempt.
 *
 * @param int $courseid Course id.
 * @param int $cmid Quiz course-module id.
 * @param int $studentid Student id.
 * @param int $reportid A quizaccess_proctoring_logs id for the attempt.
 * @return array Risk score template data.
 */
function quizaccess_proctoring_calculate_attempt_risk(int $courseid, int $cmid, int $studentid, int $reportid): array {
    return \quizaccess_proctoring\local\risk_calculator::calculate_attempt($courseid, $cmid, $studentid, $reportid);
}

/**
 * Build a 1-3 sentence plain-language summary from risk factors and AI outcome.
 *
 * @param array $risk Result of quizaccess_proctoring_calculate_attempt_risk().
 * @param stdClass|false $aireview AI review row or false.
 * @return string One to three sentences; empty string only when there is genuinely nothing to report.
 */
function quizaccess_proctoring_build_session_summary(array $risk, $aireview): string {
    return \quizaccess_proctoring\local\session_summary::build($risk, $aireview);
}

/**
 * Get effective risk review settings for a course-module quiz.
 *
 * @param int $cmid Quiz course-module id.
 * @return array Effective settings.
 */
function quizaccess_proctoring_get_effective_risk_review_settings(int $cmid): array {
    global $DB;

    $validactions = [
        QUIZACCESS_PROCTORING_RISK_ACTION_DISABLED,
        QUIZACCESS_PROCTORING_RISK_ACTION_HOLD,
        QUIZACCESS_PROCTORING_RISK_ACTION_AUTO_FAIL,
    ];
    $quizid = 0;
    $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, IGNORE_MISSING);
    if ($cm) {
        $quizid = (int)$cm->instance;
    }
    // The quiz's proctoring profile, where it has one, stands in for the site defaults.
    $profile = \quizaccess_proctoring\local\profile::class;
    $siteaction = (int)$profile::config($quizid, 'riskreviewenabled');
    if (!in_array($siteaction, $validactions, true)) {
        $siteaction = QUIZACCESS_PROCTORING_RISK_ACTION_DISABLED;
    }
    $sitethreshold = (int)$profile::config($quizid, 'riskreviewthreshold');
    if ($sitethreshold <= 0) {
        $sitethreshold = 80;
    }
    $sitethreshold = max(1, min(100, $sitethreshold));
    $quizsetting = $quizid > 0 ? $DB->get_record('quizaccess_proctoring', ['quizid' => $quizid]) : false;
    $mode = isset($quizsetting->riskreviewmode) ? (int)$quizsetting->riskreviewmode : -1;
    if (!in_array($mode, array_merge([-1], $validactions), true)) {
        $mode = -1;
    }
    $action = $mode === -1 ? $siteaction : $mode;
    $threshold = isset($quizsetting->riskreviewthreshold) && (int)$quizsetting->riskreviewthreshold > 0
        ? max(1, min(100, (int)$quizsetting->riskreviewthreshold))
        : $sitethreshold;

    return [
        'enabled' => $action !== QUIZACCESS_PROCTORING_RISK_ACTION_DISABLED,
        'action' => $action,
        'threshold' => $threshold,
        'mode' => $mode,
    ];
}

/**
 * Determine whether a submission anywhere on the site can still open an active risk hold.
 *
 * The site-wide review queue is fed only by active holds opened at attempt submission, so a report
 * that says "queue is clear" is only telling the truth while some route to an active hold exists.
 * Three routes do it: the site action set to hold; any quiz overriding the site with its own hold
 * mode; or a configured cheating lockout, which keeps the hold machinery running for quizzes that
 * have not explicitly opted out. Auto-fail is deliberately not one of them - it writes a terminal
 * decision that lands in Escalated cases without ever waiting for a reviewer.
 *
 * @return string 'reachable' when active holds can still be opened, 'autofailonly' when the only
 *                configured action fails attempts outright, or 'off' when nothing opens a hold.
 */
function quizaccess_proctoring_risk_hold_reachability(): string {
    global $DB;

    $siteaction = (int)get_config('quizaccess_proctoring', 'riskreviewenabled');
    $holdreachable = $siteaction === QUIZACCESS_PROCTORING_RISK_ACTION_HOLD
        || quizaccess_proctoring_get_cheating_lockout_days() > 0
        || $DB->record_exists('quizaccess_proctoring', ['riskreviewmode' => QUIZACCESS_PROCTORING_RISK_ACTION_HOLD])
        || \quizaccess_proctoring\local\profile::quiz_inherits_risk_action(QUIZACCESS_PROCTORING_RISK_ACTION_HOLD);
    if ($holdreachable) {
        return 'reachable';
    }

    $autofailreachable = $siteaction === QUIZACCESS_PROCTORING_RISK_ACTION_AUTO_FAIL
        || $DB->record_exists('quizaccess_proctoring', ['riskreviewmode' => QUIZACCESS_PROCTORING_RISK_ACTION_AUTO_FAIL])
        || \quizaccess_proctoring\local\profile::quiz_inherits_risk_action(QUIZACCESS_PROCTORING_RISK_ACTION_AUTO_FAIL);
    if (!$autofailreachable) {
        return 'off';
    }

    // Review-only evidence never fails an attempt automatically: when it is what takes an
    // attempt over the threshold, auto-fail mode holds the attempt for a reviewer instead
    // (CPIT-468), so the review queue is reachable whenever such a detector is running.
    if (
        (int)get_config('quizaccess_proctoring', 'detectmultiplefaces') === 1
        && \quizaccess_proctoring\local\risk_calculator::factor_enabled_anywhere('multiplefaces')
    ) {
        return 'reachable';
    }
    // The AI-review-confirmed factor is review-only too (CPIT-483): with event AI review
    // running it can hold an attempt for a reviewer under auto-fail mode just the same.
    if (
        quizaccess_proctoring_event_ai_review_active()
        && \quizaccess_proctoring\local\risk_calculator::factor_enabled_anywhere('aireviewconfirmed')
    ) {
        return 'reachable';
    }

    return 'autofailonly';
}

/**
 * Determine whether students should see high-risk hold notices after submission.
 *
 * @return bool True when student notices are enabled.
 */
function quizaccess_proctoring_student_hold_notice_enabled(): bool {
    $enabled = get_config('quizaccess_proctoring', 'studentholdnoticeenabled');
    return $enabled === false ? true : (int)$enabled === 1;
}

/**
 * Render one pending ID exception request's reason for a staff table cell.
 *
 * Shows the category the student picked, then their own words underneath - that
 * explanation is the whole point of asking, so it belongs in the list rather than behind
 * another click. Shared by the per-exam panel and the site-wide Proctoring reports tab.
 *
 * @param array $request One record from id_exception::pending_requests().
 * @return string Safe HTML for the reason cell.
 */
function quizaccess_proctoring_render_id_exception_reason(array $request): string {
    $component = 'quizaccess_proctoring';
    $html = html_writer::div(
        s(\quizaccess_proctoring\local\id_exception::reason_label($request)),
        'font-weight-bold fw-bold'
    );

    if (trim((string)$request['detail']) !== '') {
        $html .= html_writer::div(s($request['detail']), 'small');
    }
    if (trim((string)$request['alternatives']) !== '') {
        $html .= html_writer::div(
            s(get_string('idexemption:altlabel', $component)) . ' ' . s($request['alternatives']),
            'small text-muted'
        );
    }
    if (trim((string)$request['detail']) === '') {
        $html .= html_writer::div(s(get_string('idexemption:nodetail', $component)), 'small text-muted');
    }

    return $html;
}

/**
 * Get the configured Student Affairs review window.
 *
 * @return int Review window in days. Zero disables automatic release.
 */
function quizaccess_proctoring_get_risk_review_auto_release_days(): int {
    $configured = get_config('quizaccess_proctoring', 'riskreviewautoreleasedays');
    $days = $configured === false ? 7 : (int)$configured;
    return max(0, min(365, $days));
}

/**
 * Get the configured auto-release risk ceiling.
 *
 * Expired active risk holds whose risk score is at or above this ceiling are retained for human
 * review instead of being automatically released. Any value above the maximum achievable score
 * disables the ceiling so every expired hold is auto-released. With the 100-point score cap
 * enabled the maximum is 100, so 101 disables it; with the cap disabled the maximum is the sum of
 * the enabled factors' caps, so ceilings above 100 remain genuine ceilings for uncapped scores.
 *
 * With nothing configured the ceiling is the start of the Critical band (CPIT-465): a Critical
 * hold waits for a reviewer rather than being released unseen when its review window ends.
 *
 * @return int Ceiling from 0 to one above the maximum achievable score.
 */
function quizaccess_proctoring_get_risk_review_ceiling(): int {
    $maxscore = \quizaccess_proctoring\local\risk_calculator::max_possible_score();
    $configured = get_config('quizaccess_proctoring', 'riskreviewceiling');
    $ceiling = $configured === false
        ? \quizaccess_proctoring\local\risk_calculator::get_level_boundaries()['critical']
        : (int)$configured;
    return max(0, min($maxscore + 1, $ceiling));
}

/**
 * When an active hold will be released automatically, if ever.
 *
 * Mirrors {@see quizaccess_proctoring_auto_release_expired_risk_holds()}: an active hold is released
 * once its review window has passed, unless the ceiling is enabled and the hold's risk score is at
 * or above it. The hourly task does the release, so the time is the earliest it can happen.
 *
 * @param stdClass $hold Hold record (status, timecreated, riskscore).
 * @return int Unix time of the automatic release, or 0 when the hold will not be released automatically.
 */
function quizaccess_proctoring_risk_hold_auto_release_time(stdClass $hold): int {
    $days = quizaccess_proctoring_get_risk_review_auto_release_days();
    if ($days <= 0 || (int)$hold->status !== QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE || (int)$hold->timecreated <= 0) {
        return 0;
    }
    $ceiling = quizaccess_proctoring_get_risk_review_ceiling();
    $ceilingenabled = $ceiling <= \quizaccess_proctoring\local\risk_calculator::max_possible_score();
    if ($ceilingenabled && (int)$hold->riskscore >= $ceiling) {
        return 0;
    }
    return (int)$hold->timecreated + $days * DAYSECS;
}

/**
 * Get the configured AI image review trigger mode.
 *
 * Selects when AI image review is enqueued at submission: "everyattempt" enqueues review for every
 * proctored attempt (still requiring AI review to be configured and enabled), while "threshold"
 * enqueues review only when the attempt risk score is at or above the AI image review trigger
 * threshold.
 *
 * @return string One of 'everyattempt' or 'threshold'. Defaults to 'threshold'.
 */
function quizaccess_proctoring_get_ai_review_trigger_mode(): string {
    $mode = (string)get_config('quizaccess_proctoring', 'aireviewtriggermode');
    if (!in_array($mode, ['everyattempt', 'threshold'], true)) {
        $mode = 'threshold';
    }
    return $mode;
}

/**
 * Normalize an OpenAI-compatible endpoint to the chat completions route when only the service root is configured.
 *
 * @param string $endpoint Configured endpoint URL.
 * @return string Endpoint URL to call.
 */
function quizaccess_proctoring_normalize_compatible_ai_endpoint(string $endpoint): string {
    return \quizaccess_proctoring\local\outbound_endpoint_validator::normalize_compatible_endpoint($endpoint);
}

/**
 * Validates a configured outbound endpoint before the server sends proctoring images to it.
 *
 * @param string $endpoint Endpoint URL.
 * @return string Trimmed endpoint URL.
 * @throws moodle_exception If the endpoint is invalid or resolves to a blocked address.
 */
function quizaccess_proctoring_validate_outbound_endpoint(string $endpoint): string {
    return \quizaccess_proctoring\local\outbound_endpoint_validator::validate($endpoint);
}

/**
 * Resolves a host to IP addresses for outbound endpoint validation.
 *
 * @param string $host Hostname or IP address.
 * @return array IP addresses.
 */
function quizaccess_proctoring_resolve_outbound_host_ips(string $host): array {
    return \quizaccess_proctoring\local\outbound_endpoint_validator::resolve_host_ips($host);
}

/**
 * Get configured AI image review settings.
 *
 * @return array Normalized AI review settings.
 */
function quizaccess_proctoring_get_ai_review_settings(): array {
    $provider = (string)get_config('quizaccess_proctoring', 'aireviewprovider');
    if (!in_array($provider, ['openai', 'anthropic', 'compatible'], true)) {
        $provider = 'none';
    }

    $triggerthreshold = (int)get_config('quizaccess_proctoring', 'aireviewtriggerthreshold');
    if ($triggerthreshold <= 0) {
        $triggerthreshold = 80;
    }
    $decisionthreshold = (int)get_config('quizaccess_proctoring', 'aireviewdecisionthreshold');
    if ($decisionthreshold <= 0) {
        $decisionthreshold = 80;
    }
    $maximages = (int)get_config('quizaccess_proctoring', 'aireviewmaximages');
    if ($maximages <= 0) {
        $maximages = 6;
    }
    $desktopmode = (string)get_config('quizaccess_proctoring', 'aireviewdesktopmode');
    if (!in_array($desktopmode, ['off', 'threshold', 'aitool', 'all'], true)) {
        $desktopmode = 'threshold';
    }

    return [
        'enabled' => (int)get_config('quizaccess_proctoring', 'aireviewenabled') === 1,
        'provider' => $provider,
        'desktopmode' => $desktopmode,
        'openaiapikey' => (string)get_config('quizaccess_proctoring', 'aireviewopenaiapikey'),
        'openaimodel' => trim((string)get_config('quizaccess_proctoring', 'aireviewopenaimodel')) ?: 'gpt-5.4-mini',
        'anthropicapikey' => (string)get_config('quizaccess_proctoring', 'aireviewanthropicapikey'),
        'anthropicmodel' => trim((string)get_config('quizaccess_proctoring', 'aireviewanthropicmodel')) ?:
            'claude-sonnet-4-5-20250929',
        'compatibleendpoint' => quizaccess_proctoring_normalize_compatible_ai_endpoint(
            (string)get_config('quizaccess_proctoring', 'aireviewcompatibleendpoint')
        ),
        'compatibleapikey' => (string)get_config('quizaccess_proctoring', 'aireviewcompatibleapikey'),
        'compatiblemodel' => trim((string)get_config('quizaccess_proctoring', 'aireviewcompatiblemodel')),
        'triggerthreshold' => max(1, min(100, $triggerthreshold)),
        'decisionthreshold' => max(1, min(100, $decisionthreshold)),
        'maximages' => max(1, min(12, $maximages)),
    ];
}

/**
 * Determine whether AI review has enough configuration to run.
 *
 * @param array|null $settings Optional normalized settings.
 * @return bool True when AI image review can run.
 */
function quizaccess_proctoring_ai_review_configured(?array $settings = null): bool {
    $settings = $settings ?? quizaccess_proctoring_get_ai_review_settings();

    if (empty($settings['enabled'])) {
        return false;
    }

    return quizaccess_proctoring_ai_review_provider_configured((string)$settings['provider'], $settings);
}

/**
 * Whether event-level AI reviews of desktop captures can run at all (CPIT-483).
 *
 * The AI-review-confirmed risk factor reads these reviews' verdicts, so reports need to know
 * whether the monitor behind it is armed: AI review configured and the desktop-event mode on.
 *
 * @param array|null $settings Optional normalized settings.
 * @return bool
 */
function quizaccess_proctoring_event_ai_review_active(?array $settings = null): bool {
    $settings = $settings ?? quizaccess_proctoring_get_ai_review_settings();

    return quizaccess_proctoring_ai_review_configured($settings)
        && (string)($settings['desktopmode'] ?? 'off') !== 'off';
}

/**
 * Determine whether a specific AI review provider has enough configuration to run.
 *
 * @param string $provider Provider key.
 * @param array|null $settings Optional normalized settings.
 * @return bool True when the provider can be called.
 */
function quizaccess_proctoring_ai_review_provider_configured(string $provider, ?array $settings = null): bool {
    $settings = $settings ?? quizaccess_proctoring_get_ai_review_settings();

    switch ($provider) {
        case 'openai':
            return !empty($settings['openaiapikey']) && !empty($settings['openaimodel']);
        case 'anthropic':
            return !empty($settings['anthropicapikey']) && !empty($settings['anthropicmodel']);
        case 'compatible':
            if (empty($settings['compatibleendpoint']) || empty($settings['compatiblemodel'])) {
                return false;
            }
            try {
                quizaccess_proctoring_validate_outbound_endpoint((string)$settings['compatibleendpoint']);
            } catch (moodle_exception $e) {
                return false;
            }
            return true;
        default:
            return false;
    }
}

/**
 * Get a readable AI review provider label.
 *
 * @param string $provider Provider key.
 * @return string Provider label.
 */
function quizaccess_proctoring_get_ai_review_provider_label(string $provider): string {
    $key = 'setting:aireviewprovider_' . $provider;
    if (get_string_manager()->string_exists($key, 'quizaccess_proctoring')) {
        return get_string($key, 'quizaccess_proctoring');
    }

    return strtoupper($provider);
}

/**
 * Get the configured model name for the active AI review provider.
 *
 * @param array $settings Normalized AI review settings.
 * @return string Active provider model.
 */
function quizaccess_proctoring_get_ai_review_model(array $settings): string {
    switch ($settings['provider']) {
        case 'anthropic':
            return (string)$settings['anthropicmodel'];
        case 'compatible':
            return (string)$settings['compatiblemodel'];
        case 'openai':
        default:
            return (string)$settings['openaimodel'];
    }
}

/**
 * Get the latest AI review record for an attempt or report.
 *
 * @param int $courseid Course id.
 * @param int $cmid Quiz course-module id.
 * @param int $userid User id.
 * @param int $attemptid Quiz attempt id.
 * @param int $reportid Proctoring report id.
 * @return stdClass|false AI review record or false.
 */
function quizaccess_proctoring_get_ai_review(
    int $courseid,
    int $cmid,
    int $userid,
    int $attemptid = 0,
    int $reportid = 0
) {
    global $DB;

    $where = 'courseid = :courseid AND quizid = :cmid AND userid = :userid';
    $params = [
        'courseid' => $courseid,
        'cmid' => $cmid,
        'userid' => $userid,
    ];
    if ($attemptid > 0) {
        $where .= ' AND attemptid = :attemptid';
        $params['attemptid'] = $attemptid;
    } else if ($reportid > 0) {
        $where .= ' AND reportid = :reportid';
        $params['reportid'] = $reportid;
    }
    $where .= ' AND eventid = :eventid AND reviewtype = :reviewtype';
    $params['eventid'] = 0;
    $params['reviewtype'] = 'attempt';

    $records = $DB->get_records_select(
        'quizaccess_proctoring_ai_reviews',
        $where,
        $params,
        'id DESC',
        '*',
        0,
        1
    );

    return $records ? reset($records) : false;
}

/**
 * Get the latest AI review record for one suspicious activity event.
 *
 * @param int $eventid Proctoring event id.
 * @return stdClass|false AI review record or false.
 */
function quizaccess_proctoring_get_ai_event_review(int $eventid) {
    global $DB;

    if ($eventid <= 0) {
        return false;
    }

    $records = $DB->get_records(
        'quizaccess_proctoring_ai_reviews',
        ['eventid' => $eventid, 'reviewtype' => 'event'],
        'id DESC',
        '*',
        0,
        1
    );

    return $records ? reset($records) : false;
}

/**
 * Determine whether a desktop event should be queued for immediate AI review.
 *
 * @param stdClass $event Proctoring event row.
 * @param array $settings Normalized AI review settings.
 * @return bool True when the event should be queued.
 */
function quizaccess_proctoring_should_queue_event_ai_review(stdClass $event, array $settings): bool {
    if (
        empty($event->screenshoturl) || in_array(
            (string)$event->eventtype,
            \quizaccess_proctoring\local\monitoring_coverage::NEUTRAL_EVENTS,
            true
        )
    ) {
        return false;
    }

    $eventtype = (string)$event->eventtype;
    $aitoolrelevantevents = [
        'possible_ai_tool',
        'focus_lost',
        'tab_hidden',
        'page_exit',
    ];
    $mode = (string)($settings['desktopmode'] ?? 'threshold');
    if ($mode === 'all') {
        return true;
    }
    if ($mode === 'aitool' || $mode === 'threshold') {
        return in_array($eventtype, $aitoolrelevantevents, true);
    }

    return false;
}

/**
 * Queue an AI image review for a high-risk attempt.
 *
 * @param int $courseid Course id.
 * @param int $cmid Quiz course-module id.
 * @param int $userid User id.
 * @param int $attemptid Quiz attempt id.
 * @param int $reportid Proctoring report id.
 * @param int $holdid Risk hold id, or zero if no hold was applied.
 * @param int $riskscore Risk score that triggered review.
 * @param int $triggerthreshold AI review trigger threshold.
 * @param bool $force When true, bypass the risk-score threshold gate and enqueue regardless of
 *      the score (used by the 'everyattempt' trigger mode). Defaults to false so existing callers
 *      preserve the threshold-gating behavior ('threshold' mode).
 * @return int AI review id, or zero when not queued.
 */
function quizaccess_proctoring_queue_ai_review(
    int $courseid,
    int $cmid,
    int $userid,
    int $attemptid,
    int $reportid,
    int $holdid,
    int $riskscore,
    int $triggerthreshold,
    bool $force = false
): int {
    global $DB;

    $settings = quizaccess_proctoring_get_ai_review_settings();
    // Delegate the enqueue decision to the pure helper. When $force is true the effective trigger
    // mode is 'everyattempt' (threshold gate bypassed); otherwise it is 'threshold' (score-gated),
    // which preserves the prior behavior for existing callers.
    $configured = quizaccess_proctoring_ai_review_configured($settings);
    $mode = $force ? 'everyattempt' : 'threshold';
    if (!quizaccess_proctoring_should_enqueue_ai_review($configured, $mode, $riskscore, (int)$settings['triggerthreshold'])) {
        return 0;
    }
    $model = quizaccess_proctoring_get_ai_review_model($settings);

    $existing = quizaccess_proctoring_get_ai_review($courseid, $cmid, $userid, $attemptid, $reportid);
    if ($existing) {
        $existing->holdid = $holdid > 0 ? $holdid : (int)$existing->holdid;
        $existing->riskscore = $riskscore;
        $existing->triggerthreshold = $triggerthreshold;
        $existing->provider = $settings['provider'];
        $existing->model = $model;
        $existing->timemodified = time();
        if ((int)$existing->status === QUIZACCESS_PROCTORING_AI_REVIEW_FAILED) {
            $existing->status = QUIZACCESS_PROCTORING_AI_REVIEW_QUEUED;
            $existing->errormessage = '';
        }
        $DB->update_record('quizaccess_proctoring_ai_reviews', $existing);
        return (int)$existing->id;
    }

    $now = time();
    $review = (object)[
        'courseid' => $courseid,
        'quizid' => $cmid,
        'userid' => $userid,
        'attemptid' => $attemptid,
        'reportid' => $reportid,
        'eventid' => 0,
        'reviewtype' => 'attempt',
        'holdid' => $holdid,
        'riskscore' => $riskscore,
        'triggerthreshold' => $triggerthreshold,
        'provider' => $settings['provider'],
        'model' => $model,
        'reviewscore' => 0,
        'decision' => '',
        'status' => QUIZACCESS_PROCTORING_AI_REVIEW_QUEUED,
        'summary' => '',
        'evidence' => '',
        'rawresponse' => '',
        'errormessage' => '',
        'timecreated' => $now,
        'timemodified' => $now,
        'timereviewed' => 0,
    ];

    return (int)$DB->insert_record('quizaccess_proctoring_ai_reviews', $review, true);
}

/**
 * Queue an AI review for a single desktop violation screenshot.
 *
 * @param int $eventid Proctoring event id.
 * @return int AI review id, or zero when not queued.
 */
function quizaccess_proctoring_queue_event_ai_review(int $eventid): int {
    global $DB;

    if ($eventid <= 0) {
        return 0;
    }

    $settings = quizaccess_proctoring_get_ai_review_settings();
    if (!quizaccess_proctoring_ai_review_configured($settings)) {
        return 0;
    }

    $event = $DB->get_record('quizaccess_proctoring_events', ['id' => $eventid]);
    if (!$event || !quizaccess_proctoring_should_queue_event_ai_review($event, $settings)) {
        return 0;
    }

    $model = quizaccess_proctoring_get_ai_review_model($settings);
    $existing = quizaccess_proctoring_get_ai_event_review($eventid);
    if ($existing) {
        $existing->provider = $settings['provider'];
        $existing->model = $model;
        $existing->timemodified = time();
        if ((int)$existing->status === QUIZACCESS_PROCTORING_AI_REVIEW_FAILED) {
            $existing->status = QUIZACCESS_PROCTORING_AI_REVIEW_QUEUED;
            $existing->errormessage = '';
        }
        $DB->update_record('quizaccess_proctoring_ai_reviews', $existing);
        return (int)$existing->id;
    }

    $now = time();
    $review = (object)[
        'courseid' => (int)$event->courseid,
        'quizid' => (int)$event->quizid,
        'userid' => (int)$event->userid,
        'attemptid' => (int)$event->attemptid,
        'reportid' => (int)$event->reportid,
        'eventid' => (int)$event->id,
        'reviewtype' => 'event',
        'holdid' => 0,
        'riskscore' => 0,
        'triggerthreshold' => (int)$settings['triggerthreshold'],
        'provider' => $settings['provider'],
        'model' => $model,
        'reviewscore' => 0,
        'decision' => '',
        'status' => QUIZACCESS_PROCTORING_AI_REVIEW_QUEUED,
        'summary' => '',
        'evidence' => '',
        'rawresponse' => '',
        'errormessage' => '',
        'timecreated' => $now,
        'timemodified' => $now,
        'timereviewed' => 0,
    ];

    return (int)$DB->insert_record('quizaccess_proctoring_ai_reviews', $review, true);
}

/**
 * Get an AI review status label.
 *
 * Once an AI review row exists, its status is presented as one of three variants:
 * pending (QUEUED or PROCESSING), completed (COMPLETE), or tool-failure (FAILED).
 * The "Not queued" presentation is reserved for attempts that have no AI review row
 * at all, so it is intentionally never returned by this function.
 *
 * @param int $status Review status.
 * @return string Status label.
 */
function quizaccess_proctoring_get_ai_review_status_label(int $status): string {
    switch ($status) {
        case QUIZACCESS_PROCTORING_AI_REVIEW_COMPLETE:
            return get_string('aireview:statuscomplete', 'quizaccess_proctoring');
        case QUIZACCESS_PROCTORING_AI_REVIEW_FAILED:
            return get_string('aireview:statustoolfailure', 'quizaccess_proctoring');
        case QUIZACCESS_PROCTORING_AI_REVIEW_QUEUED:
        case QUIZACCESS_PROCTORING_AI_REVIEW_PROCESSING:
        default:
            return get_string('aireview:statuspending', 'quizaccess_proctoring');
    }
}

/**
 * Get an AI review decision label.
 *
 * @param string $decision Stored decision key.
 * @return string Decision label.
 */
function quizaccess_proctoring_get_ai_review_decision_label(string $decision): string {
    $key = 'aireview:decision:' . $decision;
    if (get_string_manager()->string_exists($key, 'quizaccess_proctoring')) {
        return get_string($key, 'quizaccess_proctoring');
    }

    return ucfirst(str_replace('_', ' ', $decision));
}

/**
 * Format an AI review record for report templates.
 *
 * @param stdClass $aireview AI review row.
 * @param array|null $settings Optional normalized settings.
 * @return array Template data.
 */
function quizaccess_proctoring_format_ai_review_for_template(stdClass $aireview, ?array $settings = null): array {
    $settings = $settings ?? quizaccess_proctoring_get_ai_review_settings();
    $evidence = json_decode((string)$aireview->evidence, true);
    if (!is_array($evidence)) {
        $evidence = [];
    }

    $evidenceitems = [];
    foreach ($evidence as $item) {
        if (trim((string)$item) !== '') {
            $evidenceitems[] = ['text' => (string)$item];
        }
    }

    $iscomplete = (int)$aireview->status === QUIZACCESS_PROCTORING_AI_REVIEW_COMPLETE;
    $isfailed = (int)$aireview->status === QUIZACCESS_PROCTORING_AI_REVIEW_FAILED;
    $isqueued = (int)$aireview->status === QUIZACCESS_PROCTORING_AI_REVIEW_QUEUED;
    $isprocessing = (int)$aireview->status === QUIZACCESS_PROCTORING_AI_REVIEW_PROCESSING;
    $decisionthreshold = (int)($settings['decisionthreshold'] ?? 80);
    $isflagged = $iscomplete &&
        (int)$aireview->reviewscore >= $decisionthreshold &&
        (string)$aireview->decision === 'highly_suspicious';
    $decisionlabel = quizaccess_proctoring_get_ai_review_decision_label((string)$aireview->decision);
    $statuslabel = quizaccess_proctoring_get_ai_review_status_label((int)$aireview->status);
    $score = (int)$aireview->reviewscore;
    $badgeclass = 'badge badge-info';
    if ($iscomplete) {
        $badgeclass = $isflagged ? 'badge badge-danger' : 'badge badge-success';
    } else if ($isfailed) {
        // A tool failure is not student-attributable risk, so present it neutrally
        // rather than with the danger styling reserved for flagged student risk.
        $badgeclass = 'badge badge-secondary proctoring-ai-toolfailure';
    }

    return [
        'statuslabel' => $statuslabel,
        'badgeclass' => $badgeclass,
        'toolfailureclass' => 'proctoring-ai-toolfailure',
        'toolfailurenotice' => $isfailed
            ? get_string('aireview:toolfailurenotice', 'quizaccess_proctoring')
            : '',
        'provider' => strtoupper((string)$aireview->provider),
        'providerlabel' => quizaccess_proctoring_get_ai_review_provider_label((string)$aireview->provider),
        'model' => $aireview->model,
        'reviewscore' => $score,
        'reviewscorelabel' => $iscomplete ? get_string('aireview:scorelabel', 'quizaccess_proctoring', $score) : '',
        'decisionlabel' => $decisionlabel,
        'summary' => $aireview->summary,
        'evidenceitems' => $evidenceitems,
        'hasevidence' => !empty($evidenceitems),
        'errormessage' => $aireview->errormessage,
        'haserror' => trim((string)$aireview->errormessage) !== '',
        'iscomplete' => $iscomplete,
        'isfailed' => $isfailed,
        'isqueued' => $isqueued,
        'isprocessing' => $isprocessing,
        'isflagged' => $isflagged,
        'thresholdlabel' => get_string(
            'aireview:thresholdlabel',
            'quizaccess_proctoring',
            $decisionthreshold
        ),
        'timereviewed' => !empty($aireview->timereviewed) ? userdate((int)$aireview->timereviewed) : '',
        'compactlabel' => $iscomplete
            ? $score . '/100 ' . $decisionlabel
            : $statuslabel,
    ];
}

/**
 * Get the effective risk record for an attempt, prioritizing terminal automatic failure.
 *
 * @param int $courseid Course id.
 * @param int $cmid Quiz course-module id.
 * @param int $userid User id.
 * @param int $attemptid Quiz attempt id.
 * @param int $reportid Proctoring report id.
 * @param bool $activeonly True to only return active holds.
 * @return stdClass|false Hold record or false.
 */
function quizaccess_proctoring_get_risk_hold(
    int $courseid,
    int $cmid,
    int $userid,
    int $attemptid = 0,
    int $reportid = 0,
    bool $activeonly = false
) {
    global $DB;

    $where = 'courseid = :courseid AND quizid = :cmid AND userid = :userid';
    $params = [
        'courseid' => $courseid,
        'cmid' => $cmid,
        'userid' => $userid,
    ];
    if ($attemptid > 0) {
        $where .= ' AND attemptid = :attemptid';
        $params['attemptid'] = $attemptid;
    } else if ($reportid > 0) {
        $where .= ' AND reportid = :reportid';
        $params['reportid'] = $reportid;
    }
    if ($activeonly) {
        $where .= ' AND status = :status';
        $params['status'] = QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE;
        $records = $DB->get_records_select(
            'quizaccess_proctoring_risk_holds',
            $where,
            $params,
            'id DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : false;
    }

    $records = $DB->get_records_select('quizaccess_proctoring_risk_holds', $where, $params, 'id DESC');
    return quizaccess_proctoring_pick_risk_hold($records);
}

/**
 * The one hold to show for an attempt, from all its hold records.
 *
 * A terminal automatic-failure decision wins over any duplicate active or released history.
 * Otherwise the historical active -> confirmed -> released display precedence holds. Shared with
 * the attempts report's bulk export, which loads every row's holds in one query (CPIT-515).
 *
 * @param array $records The attempt's hold records, newest first.
 * @return stdClass|false The hold, or false when there are none.
 */
function quizaccess_proctoring_pick_risk_hold(array $records) {
    if (!$records) {
        return false;
    }

    $statuspriority = [
        QUIZACCESS_PROCTORING_RISK_HOLD_AUTO_FAILED,
        QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE,
        QUIZACCESS_PROCTORING_RISK_HOLD_CONFIRMED,
        QUIZACCESS_PROCTORING_RISK_HOLD_RELEASED,
    ];
    foreach ($statuspriority as $preferredstatus) {
        foreach ($records as $record) {
            if ((int)$record->status === $preferredstatus) {
                return $record;
            }
        }
    }

    return reset($records);
}

/**
 * Get a display label for a risk hold status.
 *
 * @param stdClass $hold Hold record.
 * @return string Localized status label.
 */
function quizaccess_proctoring_get_risk_hold_status_label(stdClass $hold): string {
    switch ((int)$hold->status) {
        case QUIZACCESS_PROCTORING_RISK_HOLD_AUTO_FAILED:
            return get_string('riskreview:autofailed', 'quizaccess_proctoring');
        case QUIZACCESS_PROCTORING_RISK_HOLD_CONFIRMED:
            return get_string('riskreview:confirmed', 'quizaccess_proctoring');
        case QUIZACCESS_PROCTORING_RISK_HOLD_RELEASED:
            return get_string('riskreview:released', 'quizaccess_proctoring');
        case QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE:
        default:
            return get_string('riskreview:active', 'quizaccess_proctoring');
    }
}

/**
 * Build the student-facing notice for an active high-risk review hold.
 *
 * @param stdClass $hold Active risk hold.
 * @return string Rendered Bootstrap alert HTML.
 */
function quizaccess_proctoring_get_student_risk_hold_notice_html(stdClass $hold): string {
    $days = quizaccess_proctoring_get_risk_review_auto_release_days();
    $deadline = '';
    if ($days > 0) {
        $deadline = (int)$hold->timecreated + ($days * DAYSECS);
    }

    $message = get_string('riskreview:studentnoticebody', 'quizaccess_proctoring', (object)[
        'score' => (int)$hold->riskscore,
        'threshold' => (int)$hold->threshold,
        'days' => $days,
    ]);
    if ($deadline) {
        $message .= ' ' . ($days === 1
            ? get_string('riskreview:studentnoticereviewwindowoneday', 'quizaccess_proctoring')
            : get_string('riskreview:studentnoticereviewwindow', 'quizaccess_proctoring', $days));
        $message .= ' ' . get_string('riskreview:studentnoticedeadline', 'quizaccess_proctoring', userdate($deadline));
    } else {
        $message .= ' ' . get_string('riskreview:studentnoticenorelease', 'quizaccess_proctoring');
    }

    $title = html_writer::tag(
        'strong',
        s(get_string('riskreview:studentnoticetitle', 'quizaccess_proctoring')),
        ['class' => 'd-block mb-1']
    );

    return html_writer::tag(
        'div',
        $title . html_writer::tag('div', s($message)),
        ['class' => 'alert alert-warning quizaccess-proctoring-risk-hold-notice', 'role' => 'alert']
    );
}

/**
 * Build the student-facing notice for an attempt that ended because the face kept leaving the
 * webcam frame (CPIT-510), worded for what happened to it: held, failed, or only submitted.
 *
 * @param stdClass|null $hold The attempt's hold, or null when the outcome takes no grade action.
 * @param int $limit Strikes that ended the attempt.
 * @return string Rendered Bootstrap alert HTML.
 */
function quizaccess_proctoring_get_face_strikes_notice_html(?stdClass $hold, int $limit): string {
    $component = 'quizaccess_proctoring';
    $status = $hold ? (int)$hold->status : -1;
    $class = 'alert-info';
    if ($status === QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE) {
        $message = get_string('facestrike:noticeheld', $component, $limit);
        $days = quizaccess_proctoring_get_risk_review_auto_release_days();
        if ($days > 0) {
            $message .= ' ' . ($days === 1
                ? get_string('riskreview:studentnoticereviewwindowoneday', $component)
                : get_string('riskreview:studentnoticereviewwindow', $component, $days));
        } else {
            $message .= ' ' . get_string('riskreview:studentnoticenorelease', $component);
        }
        $class = 'alert-warning';
    } else if ($status === QUIZACCESS_PROCTORING_RISK_HOLD_AUTO_FAILED || $status === QUIZACCESS_PROCTORING_RISK_HOLD_CONFIRMED) {
        $message = get_string('facestrike:noticefailed', $component, $limit);
        $class = 'alert-danger';
    } else {
        $message = get_string('facestrike:noticesubmitted', $component, $limit);
    }

    $title = html_writer::tag('strong', s(get_string('facestrike:noticetitle', $component)), ['class' => 'd-block mb-1']);
    return html_writer::tag(
        'div',
        $title . html_writer::tag('div', s($message)),
        ['class' => 'alert ' . $class . ' quizaccess-proctoring-face-strikes-notice', 'role' => 'alert']
    );
}

/**
 * Build the student-facing notice for an automatically failed high-risk attempt.
 *
 * @param stdClass $hold Automatic-failure risk record.
 * @return string Rendered Bootstrap alert HTML.
 */
function quizaccess_proctoring_get_student_risk_failure_notice_html(stdClass $hold): string {
    $message = get_string('riskreview:autofailstudentbody', 'quizaccess_proctoring', (object)[
        'score' => (int)$hold->riskscore,
        'threshold' => (int)$hold->threshold,
    ]);
    $title = html_writer::tag(
        'strong',
        s(get_string('riskreview:autofailstudenttitle', 'quizaccess_proctoring')),
        ['class' => 'd-block mb-1']
    );

    return html_writer::tag(
        'div',
        $title . html_writer::tag('div', s($message)),
        ['class' => 'alert alert-danger quizaccess-proctoring-risk-failure-notice', 'role' => 'alert']
    );
}

/**
 * Build the student-facing notice for an attempt whose proctoring violation was confirmed.
 *
 * Shown once a reviewer confirms the violation, so the interim "Certificate review in progress"
 * notice is replaced by the outcome instead of silently disappearing from the quiz page.
 *
 * @param stdClass $hold Confirmed risk hold record.
 * @return string Rendered Bootstrap alert HTML.
 */
function quizaccess_proctoring_get_student_risk_confirmed_notice_html(stdClass $hold): string {
    $message = get_string('riskreview:confirmedstudentbody', 'quizaccess_proctoring', (object)[
        'score' => (int)$hold->riskscore,
        'threshold' => (int)$hold->threshold,
        'questions' => \quizaccess_proctoring\local\support_contact::questions_sentence(),
    ]);
    $title = html_writer::tag(
        'strong',
        s(get_string('riskreview:confirmedstudenttitle', 'quizaccess_proctoring')),
        ['class' => 'd-block mb-1']
    );

    return html_writer::tag(
        'div',
        $title . html_writer::tag('div', s($message)),
        ['class' => 'alert alert-danger quizaccess-proctoring-risk-confirmed-notice', 'role' => 'alert']
    );
}

/**
 * Get the configured high-risk attempt lockout length in days.
 *
 * @return int Number of days to block retakes. Zero means disabled.
 */
function quizaccess_proctoring_get_cheating_lockout_days(): int {
    if ((int)get_config('quizaccess_proctoring', 'cheatinglockoutenabled') !== 1) {
        return 0;
    }

    $days = (int)get_config('quizaccess_proctoring', 'cheatinglockoutdays');
    return max(0, $days);
}

/**
 * Get the active high-risk retake lockout for a student and quiz.
 *
 * Pending high-risk holds block retakes immediately so students cannot use failed
 * or throwaway attempts to test the proctoring system. Releasing a hold clears
 * the lockout. Confirmed and automatically failed attempts continue to block until
 * the same high-risk window expires.
 *
 * @param int $courseid Course id.
 * @param int $cmid Quiz course-module id.
 * @param int $userid User id.
 * @param int $now Current timestamp.
 * @return array|false Lockout details, or false when no lockout applies.
 */
function quizaccess_proctoring_get_active_cheating_lockout(
    int $courseid,
    int $cmid,
    int $userid,
    int $now = 0
) {
    global $DB;

    $days = quizaccess_proctoring_get_cheating_lockout_days();
    if ($days <= 0) {
        return false;
    }

    $now = $now > 0 ? $now : time();
    $records = $DB->get_records_select(
        'quizaccess_proctoring_risk_holds',
        'courseid = :courseid AND quizid = :cmid AND userid = :userid
            AND (status = :activestatus OR status = :confirmedstatus OR status = :autofailedstatus)',
        [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'userid' => $userid,
            'activestatus' => QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE,
            'confirmedstatus' => QUIZACCESS_PROCTORING_RISK_HOLD_CONFIRMED,
            'autofailedstatus' => QUIZACCESS_PROCTORING_RISK_HOLD_AUTO_FAILED,
        ],
        'timecreated DESC, id DESC'
    );
    if (!$records) {
        return false;
    }

    foreach ($records as $hold) {
        $anchor = (int)$hold->timecreated > 0 ? (int)$hold->timecreated : (int)$hold->timereviewed;
        if ($anchor <= 0) {
            continue;
        }
        $until = $anchor + ($days * DAYSECS);
        if ($until <= $now) {
            continue;
        }

        return [
            'hold' => $hold,
            'days' => $days,
            'until' => $until,
        ];
    }

    return false;
}

/**
 * Apply a proctoring review hold and suppress the quiz gradebook grade while active.
 *
 * @param int $courseid Course id.
 * @param int $cmid Quiz course-module id.
 * @param int $userid User id.
 * @param int $attemptid Quiz attempt id.
 * @param int $reportid Proctoring report id.
 * @param int $riskscore Risk score.
 * @param int $threshold Configured threshold.
 * @param bool $notify Whether a newly created hold tells the student it is under review. The
 *                     automatic-failure path passes false: its hold is final within the same
 *                     request, so a "wait for the review" notice would be wrong, and the
 *                     auto-fail decision notice follows anyway (PR review).
 * @return int Hold id.
 */
function quizaccess_proctoring_apply_risk_hold(
    int $courseid,
    int $cmid,
    int $userid,
    int $attemptid,
    int $reportid,
    int $riskscore,
    int $threshold,
    bool $notify = true
): int {
    global $CFG, $DB;

    require_once($CFG->dirroot . '/mod/quiz/lib.php');

    $cm = get_coursemodule_from_id('quiz', $cmid, $courseid, false, MUST_EXIST);
    $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
    $quiz->cmidnumber = $cm->idnumber;
    $quiz->visible = $cm->visible;

    // The get-or-create runs under the student's hold lock: the submission-time check and the
    // late AI-review re-evaluation (CPIT-483) can race here, and an unlocked lookup-then-insert
    // would give the student two active holds and two notices, with a release of one leaving the
    // grade locked by the other (Codex review). The lock is reentrant in-process, so the nested
    // enforce() takes it harmlessly.
    return (int)\quizaccess_proctoring\local\risk_hold_enforcer::with_lock(
        (int)$quiz->id,
        $userid,
        function() use ($DB, $quiz, $courseid, $cmid, $userid, $attemptid, $reportid, $riskscore, $threshold, $notify) {
            quiz_update_grades($quiz, $userid, false);
            $quizgrade = $DB->get_record('quiz_grades', ['quiz' => $quiz->id, 'userid' => $userid]);
            $now = time();

            $creatednew = false;
            $hold = quizaccess_proctoring_get_risk_hold($courseid, $cmid, $userid, $attemptid, $reportid, true);
            if ($hold) {
                // Never backward: when the submission check and the late AI re-evaluation overlap,
                // the slower caller arrives with the staler score, and lowering the stored score
                // could let the automatic-release ceiling release confirmed evidence (Codex review).
                $hold->riskscore = max((int)$hold->riskscore, $riskscore);
                $hold->threshold = $threshold;
                $hold->timemodified = $now;
                $DB->update_record('quizaccess_proctoring_risk_holds', $hold);
                $holdid = (int)$hold->id;
            } else {
                $hold = (object)[
                    'courseid' => $courseid,
                    'quizid' => $cmid,
                    'quizinstance' => $quiz->id,
                    'userid' => $userid,
                    'attemptid' => $attemptid,
                    'reportid' => $reportid,
                    'riskscore' => $riskscore,
                    'threshold' => $threshold,
                    'originalgrade' => $quizgrade ? $quizgrade->grade : null,
                    'status' => QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE,
                    'reviewerid' => 0,
                    'timecreated' => $now,
                    'timemodified' => $now,
                    'timereviewed' => 0,
                ];
                $holdid = $DB->insert_record('quizaccess_proctoring_risk_holds', $hold, true);
                $hold->id = $holdid;
                $creatednew = true;
            }

            // Empty and lock the gradebook grade so neither a passing grade nor a zero can
            // complete the quiz or satisfy a certificate restriction while the hold is active.
            \quizaccess_proctoring\local\risk_hold_enforcer::enforce((int)$quiz->id, $userid);

            // Tell the student their result is under review, once per hold, after the grade is
            // already withheld (CPIT-463, Student Affairs): without this the first thing they
            // heard was the decision - or a premature "course completed" message sent during
            // submission processing, before this code could run, which the notice tells them to
            // disregard.
            if ($notify && $creatednew && quizaccess_proctoring_should_notify_hold_created()) {
                quizaccess_proctoring_notify_hold_decision($hold, 'held');
            }

            return $holdid;
        }
    );
}

/**
 * Determine whether students should be notified when a hold is placed.
 *
 * @return bool True when a hold-created notification should be sent.
 */
function quizaccess_proctoring_should_notify_hold_created(): bool {
    $enabled = get_config('quizaccess_proctoring', 'holdcreatednotify');
    return $enabled === false ? true : (int)$enabled === 1;
}

/**
 * Record a failure in proctoring grade handling where staff can find it.
 *
 * debugging() alone is invisible on production sites, so the failure also goes to the PHP error
 * log (and to cron output when running from the CLI).
 *
 * @param string $action What was being done, e.g. 'applying a risk hold'.
 * @param \Throwable|string $error The exception or a short description.
 * @return void
 */
function quizaccess_proctoring_log_failure(string $action, $error): void {
    $detail = $error instanceof \Throwable ? get_class($error) . ': ' . $error->getMessage() : (string)$error;
    $message = 'quizaccess_proctoring: failed ' . $action . ': ' . $detail;
    debugging($message, DEBUG_DEVELOPER);
    error_log($message);
    if (defined('CLI_SCRIPT') && CLI_SCRIPT) {
        mtrace($message);
    }
}

/**
 * Automatically fail a submitted high-risk attempt and prevent certificate release.
 *
 * The submitted attempt score and Moodle's stored quiz grade are set to zero. The gradebook is
 * then explicitly set to zero so grading methods such as "highest attempt" cannot leave a passing
 * grade visible for an automatically failed submission. A terminal risk record is retained so the
 * release task cannot restore the grade or certificate eligibility.
 *
 * @param int $courseid Course id.
 * @param int $cmid Quiz course-module id.
 * @param int $userid User id.
 * @param int $attemptid Quiz attempt id.
 * @param int $reportid Proctoring report id.
 * @param int $riskscore Risk score.
 * @param int $threshold Configured threshold.
 * @return int Risk record id.
 */
function quizaccess_proctoring_fail_high_risk_attempt(
    int $courseid,
    int $cmid,
    int $userid,
    int $attemptid,
    int $reportid,
    int $riskscore,
    int $threshold
): int {
    global $CFG, $DB;

    require_once($CFG->dirroot . '/mod/quiz/lib.php');
    require_once($CFG->dirroot . '/mod/quiz/locallib.php');

    $cm = get_coursemodule_from_id('quiz', $cmid, $courseid, false, MUST_EXIST);
    $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
    $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid], '*', MUST_EXIST);
    if (
        (int)$attempt->quiz !== (int)$quiz->id ||
        (int)$attempt->userid !== $userid ||
        (string)$attempt->state !== 'finished'
    ) {
        throw new coding_exception('Automatic proctoring failure requires the submitted user quiz attempt.');
    }

    $quiz->cmidnumber = $cm->idnumber;
    $quiz->visible = $cm->visible;
    $transaction = $DB->start_delegated_transaction();

    $hold = $DB->get_record('quizaccess_proctoring_risk_holds', [
        'courseid' => $courseid,
        'quizid' => $cmid,
        'userid' => $userid,
        'attemptid' => $attemptid,
        'status' => QUIZACCESS_PROCTORING_RISK_HOLD_AUTO_FAILED,
    ], '*', IGNORE_MULTIPLE);
    if (!$hold) {
        $hold = quizaccess_proctoring_get_risk_hold($courseid, $cmid, $userid, $attemptid, $reportid);
    }
    if (!$hold) {
        // No held notice here: this hold turns into an automatic failure within this request,
        // and "wait for the review" would be wrong. The auto-fail notice follows below.
        $holdid = quizaccess_proctoring_apply_risk_hold(
            $courseid,
            $cmid,
            $userid,
            $attemptid,
            $reportid,
            $riskscore,
            $threshold,
            false
        );
        $hold = $DB->get_record('quizaccess_proctoring_risk_holds', ['id' => $holdid], '*', MUST_EXIST);
    } else {
        $holdid = (int)$hold->id;
    }

    if ($attempt->sumgrades === null || (float)$attempt->sumgrades !== 0.0) {
        $DB->set_field('quiz_attempts', 'sumgrades', 0, ['id' => $attemptid]);
    }

    $now = time();
    $shouldnotify = (int)$hold->status !== QUIZACCESS_PROCTORING_RISK_HOLD_AUTO_FAILED;
    $hold->riskscore = $riskscore;
    $hold->threshold = $threshold;
    $hold->status = QUIZACCESS_PROCTORING_RISK_HOLD_AUTO_FAILED;
    $hold->reviewerid = 0;
    $hold->timereviewed = $now;
    $hold->timemodified = $now;
    $DB->update_record('quizaccess_proctoring_risk_holds', $hold);

    // Regrade the quiz with this attempt scored as zero. The hold keeps it at zero, so a later
    // quiz regrade that rebuilds the attempt's marks from its answers cannot revive it.
    \quizaccess_proctoring\local\risk_hold_enforcer::enforce((int)$quiz->id, $userid);

    $transaction->allow_commit();

    if ($shouldnotify && quizaccess_proctoring_should_notify_hold_decision(false)) {
        quizaccess_proctoring_notify_hold_decision($hold, 'autofailed');
    }

    return $holdid;
}

/**
 * Release a risk hold and restore the quiz gradebook grade from Moodle quiz data.
 *
 * @param int $holdid Hold id.
 * @param int $reviewerid Reviewer user id.
 * @param bool $isautorelease True when released automatically by the expiry task.
 * @return bool True when released.
 */
function quizaccess_proctoring_release_risk_hold(int $holdid, int $reviewerid, bool $isautorelease = false): bool {
    return quizaccess_proctoring_with_risk_hold_lock($holdid, function () use ($holdid, $reviewerid, $isautorelease) {
        return quizaccess_proctoring_release_risk_hold_locked($holdid, $reviewerid, $isautorelease);
    });
}

/**
 * Run a hold decision while holding the lock for the hold's student and quiz.
 *
 * A decision changes the hold and regrades the student in one transaction, and the regrade reads
 * the student's other holds on the same quiz. Two decisions running at once could each still see
 * the other's hold as active and leave the grade held after both holds were released, so they run
 * one at a time, and the lock is held until the decision has committed.
 *
 * @param int $holdid Hold id.
 * @param callable $decision The decision; it re-reads the hold, which may have changed meanwhile.
 * @return bool The decision's result.
 */
function quizaccess_proctoring_with_risk_hold_lock(int $holdid, callable $decision): bool {
    global $DB;

    $hold = $DB->get_record('quizaccess_proctoring_risk_holds', ['id' => $holdid], 'id, quizinstance, userid', MUST_EXIST);
    return (bool)\quizaccess_proctoring\local\risk_hold_enforcer::with_lock(
        (int)$hold->quizinstance,
        (int)$hold->userid,
        $decision
    );
}

/**
 * Release a risk hold; the caller holds the hold's lock.
 *
 * @param int $holdid Hold id.
 * @param int $reviewerid Reviewer user id.
 * @param bool $isautorelease True when released automatically by the expiry task.
 * @return bool True when released.
 */
function quizaccess_proctoring_release_risk_hold_locked(int $holdid, int $reviewerid, bool $isautorelease): bool {
    global $CFG, $DB;

    $hold = $DB->get_record('quizaccess_proctoring_risk_holds', ['id' => $holdid], '*', MUST_EXIST);
    if ((int)$hold->status !== QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE) {
        return (int)$hold->status === QUIZACCESS_PROCTORING_RISK_HOLD_RELEASED;
    }

    // Never restore a sibling active row when the same attempt has a terminal automatic-failure
    // decision. This also protects legacy/concurrent duplicate rows from the auto-release task.
    $autofailconditions = [
        'courseid' => $hold->courseid,
        'quizid' => $hold->quizid,
        'userid' => $hold->userid,
        'attemptid' => $hold->attemptid,
        'status' => QUIZACCESS_PROCTORING_RISK_HOLD_AUTO_FAILED,
    ];
    if ($DB->record_exists('quizaccess_proctoring_risk_holds', $autofailconditions)) {
        return false;
    }

    // Automatic release only: recheck the ceiling against the row just read under this lock. The
    // auto-release task selects eligible holds before locking, and a late AI verdict can raise the
    // stored score past the ceiling in between (CPIT-483) - a hold the ceiling retains must not be
    // released on a stale selection. A reviewer's own release is never ceiling-gated.
    if ($isautorelease) {
        $ceiling = quizaccess_proctoring_get_risk_review_ceiling();
        if ($ceiling <= \quizaccess_proctoring\local\risk_calculator::max_possible_score()
                && (int)$hold->riskscore >= $ceiling) {
            return false;
        }
    }

    require_once($CFG->dirroot . '/mod/quiz/lib.php');
    $cm = get_coursemodule_from_id('quiz', $hold->quizid, $hold->courseid, false, MUST_EXIST);
    $quiz = $DB->get_record('quiz', ['id' => $hold->quizinstance], '*', MUST_EXIST);
    $quiz->cmidnumber = $cm->idnumber;
    $quiz->visible = $cm->visible;

    // Mark the hold released before regrading, so the regrade no longer sees it. The status
    // change and the regrade commit together: a failed regrade leaves the hold active.
    $transaction = $DB->start_delegated_transaction();
    $hold->status = QUIZACCESS_PROCTORING_RISK_HOLD_RELEASED;
    $hold->reviewerid = $reviewerid;
    $hold->timereviewed = time();
    $hold->timemodified = $hold->timereviewed;
    $DB->update_record('quizaccess_proctoring_risk_holds', $hold);

    // Unlock and restore the grade. Another hold on the same quiz (an active one on a later
    // attempt, or a confirmed one on an earlier attempt) still applies.
    \quizaccess_proctoring\local\risk_hold_enforcer::enforce((int)$quiz->id, (int)$hold->userid, true);
    $transaction->allow_commit();

    // Backdate the restored grade's dategraded to the exam completion date so that downstream
    // grade-based certificate issuance reflects when the exam was actually completed rather than
    // the (potentially much later) release date, regardless of the hold's duration
    // (Requirements 5.1, 5.2). A failure to determine or apply the date must never block the
    // release itself, so the whole operation is guarded and simply logged on error.
    try {
        $timefinish = 0;
        $attempt = $DB->get_record('quiz_attempts', ['id' => $hold->attemptid], 'id, timefinish');
        if ($attempt && (int)$attempt->timefinish > 0) {
            $timefinish = (int)$attempt->timefinish;
        }

        // Fallback to the proctoring report log timemodified, then to the current time.
        $fallback = 0;
        if ((int)$hold->reportid > 0) {
            $log = $DB->get_record('quizaccess_proctoring_logs', ['id' => $hold->reportid], 'id, timemodified');
            if ($log && (int)$log->timemodified > 0) {
                $fallback = (int)$log->timemodified;
            }
        }
        if ($fallback <= 0) {
            $fallback = time();
        }

        $dategraded = quizaccess_proctoring_certificate_date_for_release($timefinish, $fallback);

        $grades = quiz_get_user_grades($quiz, $hold->userid);
        if (!empty($grades)) {
            foreach ($grades as $grade) {
                $grade->dategraded = $dategraded;
            }
            quiz_grade_item_update($quiz, $grades);
        }
    } catch (\Throwable $e) {
        // Never let a backdating failure block the release; log and proceed.
        $message = 'quizaccess_proctoring: could not backdate released grade dategraded for hold '
            . $holdid . ': ' . $e->getMessage();
        debugging($message, DEBUG_DEVELOPER);
        if (defined('CLI_SCRIPT') && CLI_SCRIPT) {
            mtrace($message);
        }
    }

    if (quizaccess_proctoring_should_notify_hold_decision($isautorelease)) {
        quizaccess_proctoring_notify_hold_decision($hold, 'released');
    }

    return true;
}

/**
 * Partition risk holds into those eligible for automatic release and those retained for review.
 *
 * A hold is placed in the "release" bucket if and only if all of the following hold:
 *  - it is active (status === QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE);
 *  - its review window has expired, i.e. it has a positive timecreated and the elapsed time
 *    ($now - timecreated) exceeds $days converted to seconds;
 *  - its risk score is strictly below $ceiling.
 *
 * When $ceiling is greater than 100 the ceiling is treated as disabled, so every expired active
 * hold is released regardless of its risk score (preserving the prior auto-release behavior).
 *
 * Any hold that fails one of the release conditions is placed in the "retain" bucket. This helper
 * performs no database access so it can be exercised directly by property and unit tests.
 *
 * @param array $holds List of hold records (stdClass or array) with at least the
 *                      status, timecreated and riskscore fields.
 * @param int $ceiling Risk score at/above which an expired active hold is retained; a value
 *                     greater than 100 disables the ceiling and releases all expired active holds.
 * @param int $now Current time as a unix timestamp used to measure the review window.
 * @param int $days Review window length in days.
 * @return array{release: array, retain: array} Holds partitioned into release and retain buckets.
 */
function quizaccess_proctoring_auto_release_selection(array $holds, int $ceiling, int $now, int $days): array {
    $release = [];
    $retain = [];

    $window = $days * DAYSECS;

    foreach ($holds as $hold) {
        $status = (int)quizaccess_proctoring_hold_field($hold, 'status');
        $timecreated = (int)quizaccess_proctoring_hold_field($hold, 'timecreated');
        $riskscore = (int)quizaccess_proctoring_hold_field($hold, 'riskscore');

        $isactive = ($status === QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE);
        $isexpired = ($days > 0) && ($timecreated > 0) && (($now - $timecreated) > $window);
        $belowceiling = ($ceiling > 100) || ($riskscore < $ceiling);

        if ($isactive && $isexpired && $belowceiling) {
            $release[] = $hold;
        } else {
            $retain[] = $hold;
        }
    }

    return ['release' => $release, 'retain' => $retain];
}

/**
 * Read a field from a hold record that may be a stdClass or an associative array.
 *
 * @param stdClass|array $hold Hold record.
 * @param string $field Field name.
 * @param mixed $default Value returned when the field is absent.
 * @return mixed Field value or the supplied default.
 */
function quizaccess_proctoring_hold_field($hold, string $field, $default = 0) {
    if (is_array($hold)) {
        return array_key_exists($field, $hold) ? $hold[$field] : $default;
    }
    if (is_object($hold)) {
        return isset($hold->{$field}) ? $hold->{$field} : $default;
    }
    return $default;
}

/**
 * Derive the certificate state for an attempt from live hold and grade state.
 *
 * This is a pure function (no database access) so it can be exercised directly by property and
 * unit tests. It is the single source of truth for the certificate label shown by the per-quiz
 * report, the inline attempt-review panel and the cross-course dashboard, guaranteeing they agree.
 *
 * The state is derived by evaluating the inputs in the following order:
 *  0. An active or confirmed hold exists, and a course certificate was issued after the held
 *     attempt started                         -> 'conflict'  (the hold did not stop it; revoke it).
 *  1. An active hold exists                  -> 'held'      (grade/certificate held pending review).
 *  2. Otherwise a confirmed hold exists      -> 'withheld'  (violation confirmed, grade kept at zero).
 *  3. Otherwise a released hold exists        -> 'released'  (hold cleared, grade restored).
 *  4. Otherwise a non-null quiz grade exists  -> 'issued'    (certificate eligible/issued).
 *  5. Otherwise                               -> 'none'.
 *
 * Because an active or confirmed hold is evaluated before the grade, and the grade only produces
 * 'issued' when neither an active nor a confirmed hold exists, this function NEVER returns 'held'
 * or 'withheld' once a grade is present and there is no active/confirmed hold (Requirement 2.2).
 *
 * @param bool $hasactive Whether an active hold exists for the attempt.
 * @param bool $hasreleased Whether a released hold exists for the attempt.
 * @param bool $hasconfirmed Whether a confirmed (withheld) hold exists for the attempt.
 * @param bool $hasgrade Whether a non-null quiz grade exists for the attempt.
 * @param bool $certificateissued Whether a course certificate was issued after the held attempt started.
 * @return string One of 'conflict', 'held', 'withheld', 'released', 'issued' or 'none'.
 */
function quizaccess_proctoring_certificate_state(
    bool $hasactive,
    bool $hasreleased,
    bool $hasconfirmed,
    bool $hasgrade,
    bool $certificateissued = false
): string {
    if (($hasactive || $hasconfirmed) && $certificateissued) {
        return 'conflict';
    }
    if ($hasactive) {
        return 'held';
    }
    if ($hasconfirmed) {
        return 'withheld';
    }
    if ($hasreleased) {
        return 'released';
    }
    if ($hasgrade) {
        return 'issued';
    }
    return 'none';
}

/**
 * Whether a certificate actually hangs on this attempt's review (CPIT-463, Stephanie).
 *
 * A certificate hangs on the decision only when releasing the attempt passes the quiz and voiding
 * it fails it. A failing attempt fails either way, and beside an earlier passing attempt under
 * "highest grade" the quiz passes either way, so labelling either hold "Certificate withheld" is
 * wrong. The quiz grade is worked out both ways under the quiz's grading method over all the
 * student's finished attempts (quiz_attempts.sumgrades survives the hold; only the gradebook is
 * emptied), with confirmed or auto-failed attempts counting as zero, as the enforcer scores them.
 *
 * @param int $courseid Course id.
 * @param int $userid User id.
 * @param int $attemptid Quiz attempt id.
 * @return bool|null True when the decision decides the pass, false when it cannot, null when
 *         unknown (no attempt, no grade yet, no pass grade configured, or another of the
 *         student's attempts still under review) - callers keep the plain label.
 */
function quizaccess_proctoring_certificate_at_stake(int $courseid, int $userid, int $attemptid): ?bool {
    if ($attemptid <= 0) {
        return null;
    }
    $map = quizaccess_proctoring_certificates_at_stake([$attemptid => $userid]);
    return $map[$attemptid] ?? null;
}

/**
 * Bulk form of {@see quizaccess_proctoring_certificate_at_stake()} (PR #81 review).
 *
 * The Held certificates dashboard resolves every candidate hold before paginating - up to
 * thousands of rows - so the lookups run as set-based queries for the whole batch, per quiz and
 * in chunks, instead of five per attempt.
 *
 * @param array $userbyattempt Map of attemptid => expected userid.
 * @return array Map of attemptid => bool|null (see the single-attempt helper).
 */
function quizaccess_proctoring_certificates_at_stake(array $userbyattempt): array {
    global $CFG, $DB;

    $results = [];
    $ids = [];
    foreach ($userbyattempt as $attemptid => $userid) {
        $results[(int)$attemptid] = null;
        if ((int)$attemptid > 0) {
            $ids[] = (int)$attemptid;
        }
    }
    if (!$ids) {
        return $results;
    }

    try {
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');

        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'casatt');
        $attempts = $DB->get_records_select(
            'quiz_attempts',
            "id {$insql}",
            $params,
            '',
            'id, quiz, userid, state, preview, sumgrades'
        );
        if (!$attempts) {
            return $results;
        }

        $quizids = array_values(array_unique(array_map(static fn($a) => (int)$a->quiz, $attempts)));
        $usersbyquiz = [];
        foreach ($attempts as $attempt) {
            $usersbyquiz[(int)$attempt->quiz][(int)$attempt->userid] = (int)$attempt->userid;
        }

        // Every finished non-preview attempt of each (quiz, user) pair, in attempt order: with
        // several, the quiz's grading method over all of them decides the certificate (CPIT-463).
        // Read per quiz for only that quiz's held students, in chunks, so a batch spanning many
        // quizzes never fetches every student's attempts on every quiz (PR #91 review).
        $finished = [];
        foreach ($usersbyquiz as $quizid => $quizusers) {
            foreach (array_chunk(array_values($quizusers), 1000) as $chunk) {
                [$usql, $uparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'casur');
                $rs = $DB->get_recordset_sql(
                    "SELECT id, quiz, userid, attempt, sumgrades
                       FROM {quiz_attempts}
                      WHERE quiz = :casquiz AND userid {$usql} AND preview = 0 AND state = 'finished'
                   ORDER BY userid, attempt, id",
                    ['casquiz' => $quizid] + $uparams
                );
                foreach ($rs as $row) {
                    $finished[(int)$row->quiz . '-' . (int)$row->userid][(int)$row->id] = $row;
                }
                $rs->close();
            }
        }

        // The hold statuses on those attempts: a confirmed or auto-failed attempt counts as zero,
        // as the enforcer scores it, and another undecided hold leaves the outcome open.
        $finishedids = [];
        foreach ($finished as $pairattempts) {
            foreach (array_keys($pairattempts) as $finishedid) {
                $finishedids[] = (int)$finishedid;
            }
        }
        $holdstatuses = [];
        foreach (array_chunk($finishedids, 1000) as $chunk) {
            [$hsql, $hparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'cashold');
            $rs = $DB->get_recordset_select(
                'quizaccess_proctoring_risk_holds',
                "attemptid {$hsql}",
                $hparams,
                '',
                'id, attemptid, status'
            );
            foreach ($rs as $row) {
                $holdstatuses[(int)$row->attemptid][] = (int)$row->status;
            }
            $rs->close();
        }

        [$qsql, $qparams] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED, 'casqz');

        $quizzes = $DB->get_records_list('quiz', 'id', $quizids, '', 'id, course, grade, sumgrades, decimalpoints, grademethod');

        // The main quiz grade item only (itemnumber 0): an auxiliary module item would otherwise
        // be able to supply its own pass mark or adjustments (PR #81 review).
        $gradeitems = [];
        $rs = $DB->get_recordset_select(
            'grade_items',
            "itemtype = 'mod' AND itemmodule = 'quiz' AND itemnumber = 0 AND iteminstance {$qsql}",
            $qparams,
            '',
            'id, iteminstance, gradepass, multfactor, plusfactor'
        );
        foreach ($rs as $item) {
            $gradeitems[(int)$item->iteminstance] = $item;
        }
        $rs->close();

        foreach ($attempts as $attempt) {
            $attemptid = (int)$attempt->id;
            if ((int)$attempt->userid !== (int)($userbyattempt[$attemptid] ?? 0) || $attempt->sumgrades === null) {
                continue;
            }
            $quiz = $quizzes[(int)$attempt->quiz] ?? null;
            $gradeitem = $gradeitems[(int)$attempt->quiz] ?? null;
            if (!$quiz || !$gradeitem) {
                continue;
            }
            $gradepass = (float)$gradeitem->gradepass;
            if ($gradepass <= 0) {
                continue;
            }
            // A gradebook multiplicator or offset changes the final grade Moodle compares with
            // the pass grade; the raw rescaled mark no longer decides it (Codex review).
            if (abs((float)$gradeitem->multfactor - 1.0) > 1.0E-7 || abs((float)$gradeitem->plusfactor) > 1.0E-7) {
                continue;
            }

            $pairattempts = $finished[(int)$attempt->quiz . '-' . (int)$attempt->userid] ?? [];
            if (!isset($pairattempts[$attemptid])) {
                // An attempt that is not (yet) finished joins no aggregate; on its own it is
                // still judged by its mark, but beside finished attempts the outcome is unclear.
                if ($pairattempts) {
                    continue;
                }
                $pairattempts = [$attemptid => $attempt];
            }

            $voided = [];
            $open = false;
            foreach ($pairattempts as $otherid => $other) {
                if ($otherid === $attemptid) {
                    continue;
                }
                $statuses = $holdstatuses[$otherid] ?? [];
                if (in_array(QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE, $statuses, true) || $other->sumgrades === null) {
                    // Another attempt still under review, or not graded yet: what this decision
                    // changes is not known, so keep the plain label.
                    $open = true;
                    break;
                }
                if (in_array(QUIZACCESS_PROCTORING_RISK_HOLD_CONFIRMED, $statuses, true) ||
                        in_array(QUIZACCESS_PROCTORING_RISK_HOLD_AUTO_FAILED, $statuses, true)) {
                    $voided[] = $otherid;
                }
            }
            if ($open) {
                continue;
            }

            // The quiz grade if this attempt is released, and if it is voided. A certificate hangs
            // on the decision only when release passes and voiding fails: a failing attempt fails
            // either way, and beside a passing attempt under "highest grade" it passes either way.
            $released = \quizaccess_proctoring\local\risk_hold_enforcer::final_grade($quiz, $pairattempts, $voided);
            $withheld = \quizaccess_proctoring\local\risk_hold_enforcer::final_grade(
                $quiz,
                $pairattempts,
                array_merge($voided, [$attemptid])
            );
            if ($released === null) {
                continue;
            }
            // Compare at Moodle's stored grade precision (five decimals): a boundary mark such as
            // 2/3 of 100 rounds up to the stored 66.66667 and passes, keeping the plain label.
            $passes = static fn(?float $grade): bool => $grade !== null && round($grade, 5) >= round($gradepass, 5);
            $results[$attemptid] = $passes($released) && !$passes($withheld);
        }
    } catch (\Throwable $e) {
        // Unknown beats wrong: any lookup failure keeps the plain label for the whole batch.
        return array_fill_keys(array_keys($results), null);
    }

    return $results;
}

/**
 * Resolve the certificate label for an attempt from live hold and gradebook state.
 *
 * This is the single wiring point used by the per-quiz report and the cross-course dashboard so
 * the displayed certificate label always reflects the actual state rather than a stale hold row
 * (Requirements 2.1, 2.3) and never mislabels an issued certificate as withheld (Requirement 2.2).
 *
 * It gathers the live state defensively with read-only queries: any missing hold rows, missing
 * grade or query failure is treated as absent so the resolver degrades to the safest state
 * ('none') rather than raising. It then delegates the actual state derivation to the pure
 * {@see quizaccess_proctoring_certificate_state()} helper and maps the resulting state to a
 * localized label and CSS class.
 *
 * @param int $courseid Course id.
 * @param int $cmid Quiz course-module id.
 * @param int $userid User id.
 * @param int $attemptid Quiz attempt id (0 when not known; falls back to the report id).
 * @param int $reportid Proctoring report id (used when the attempt id is unknown).
 * @param array|null $precomputed Optional precomputed inputs for bulk callers: key 'atstake'
 *        (bool|null, from {@see quizaccess_proctoring_certificates_at_stake()}) skips the
 *        per-attempt lookups.
 * @return array{state:string,atstake:bool,label:string,class:string} Resolved certificate state,
 *         whether a certificate hangs on the review, label and CSS class. A held or withheld
 *         attempt below the quiz's pass grade reads "no certificate at stake" (CPIT-463).
 */
function quizaccess_proctoring_resolve_certificate_label(
    int $courseid,
    int $cmid,
    int $userid,
    int $attemptid,
    int $reportid,
    ?array $precomputed = null
): array {
    global $DB;

    $hasactive = false;
    $hasreleased = false;
    $hasconfirmed = false;
    $hasgrade = false;
    $certificateissued = false;

    // Gather the hold row(s) for the attempt defensively; a missing table/row means "absent".
    try {
        $where = 'courseid = :courseid AND quizid = :cmid AND userid = :userid';
        $params = [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'userid' => $userid,
        ];
        if ($attemptid > 0) {
            $where .= ' AND attemptid = :attemptid';
            $params['attemptid'] = $attemptid;
        } else if ($reportid > 0) {
            $where .= ' AND reportid = :reportid';
            $params['reportid'] = $reportid;
        }

        $holds = $DB->get_records_select('quizaccess_proctoring_risk_holds', $where, $params, 'status ASC, id DESC');
        foreach ($holds as $hold) {
            switch ((int)$hold->status) {
                case QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE:
                    $hasactive = true;
                    break;
                case QUIZACCESS_PROCTORING_RISK_HOLD_RELEASED:
                    // A released hold no longer withholds anything, so it cannot conflict.
                    $hasreleased = true;
                    continue 2;
                case QUIZACCESS_PROCTORING_RISK_HOLD_AUTO_FAILED:
                case QUIZACCESS_PROCTORING_RISK_HOLD_CONFIRMED:
                    $hasconfirmed = true;
                    break;
                default:
                    continue 2;
            }
            if (!$certificateissued) {
                $certificateissued = \quizaccess_proctoring\local\risk_hold_enforcer::certificate_issued_during_hold(
                    $courseid,
                    $userid,
                    (int)$hold->attemptid,
                    (int)$hold->status === QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE
                );
            }
        }
    } catch (\Throwable $e) {
        // Treat any lookup failure as "no holds"; never let the report fail on a read.
        $hasactive = $hasreleased = $hasconfirmed = $certificateissued = false;
    }

    // Reconcile against the gradebook: a non-null quiz grade means the certificate is issued/eligible.
    $hasgrade = quizaccess_proctoring_attempt_has_grade($courseid, $cmid, $userid);

    $state = quizaccess_proctoring_certificate_state(
        $hasactive,
        $hasreleased,
        $hasconfirmed,
        $hasgrade,
        $certificateissued
    );

    // A failing attempt's hold withholds a grade nobody would certify anyway: say so instead of
    // "certificate held/withheld" (CPIT-463, Stephanie). A conflict is left alone - there a
    // certificate demonstrably went out and needs revoking.
    $atstake = true;
    if (in_array($state, ['held', 'withheld'], true)) {
        // A bulk caller (the Held certificates dashboard) precomputes the tri-state for every row
        // in set-based queries and hands it in, instead of five queries per row (PR #81).
        $stake = $precomputed !== null && array_key_exists('atstake', $precomputed)
            ? $precomputed['atstake']
            : quizaccess_proctoring_certificate_at_stake($courseid, $userid, $attemptid);
        if ($stake === false) {
            $atstake = false;
        }
    }

    return [
        'state' => $state,
        'atstake' => $atstake,
        'label' => $atstake
            ? quizaccess_proctoring_certificate_state_label($state)
            : get_string('certificatestate:nocertatstake', 'quizaccess_proctoring'),
        'class' => quizaccess_proctoring_certificate_state_class($state),
    ];
}

/**
 * Determine whether a non-null quiz grade exists for a user's attempt.
 *
 * Read-only and defensive: resolves the quiz instance from the course-module id and checks the
 * quiz's stored final grade. Any missing course-module, missing grade or query failure is treated
 * as "no grade" so callers never fail on a read.
 *
 * @param int $courseid Course id.
 * @param int $cmid Quiz course-module id.
 * @param int $userid User id.
 * @return bool True when a non-null quiz grade exists.
 */
function quizaccess_proctoring_attempt_has_grade(int $courseid, int $cmid, int $userid): bool {
    global $DB;

    try {
        $cm = get_coursemodule_from_id('quiz', $cmid, $courseid, false, IGNORE_MISSING);
        if (!$cm) {
            return false;
        }
        $grade = $DB->get_field(
            'quiz_grades',
            'grade',
            ['quiz' => $cm->instance, 'userid' => $userid],
            IGNORE_MULTIPLE
        );
        return $grade !== false && $grade !== null;
    } catch (\Throwable $e) {
        return false;
    }
}

/**
 * Map a resolved certificate state to a localized label.
 *
 * Returns an empty string for the 'none' state so callers can omit the label entirely.
 *
 * @param string $state One of 'held', 'withheld', 'released', 'issued' or 'none'.
 * @return string Localized label, or '' for 'none'/unknown states.
 */
function quizaccess_proctoring_certificate_state_label(string $state): string {
    switch ($state) {
        case 'conflict':
            return get_string('certificatestate:conflict', 'quizaccess_proctoring');
        case 'held':
            return get_string('certificatestate:held', 'quizaccess_proctoring');
        case 'withheld':
            return get_string('certificatestate:withheld', 'quizaccess_proctoring');
        case 'released':
            return get_string('certificatestate:released', 'quizaccess_proctoring');
        case 'issued':
            return get_string('certificatestate:issued', 'quizaccess_proctoring');
        default:
            return '';
    }
}

/**
 * Map a resolved certificate state to a CSS class for the report/dashboard label.
 *
 * @param string $state One of 'held', 'withheld', 'released', 'issued' or 'none'.
 * @return string CSS class, or '' for 'none'/unknown states.
 */
function quizaccess_proctoring_certificate_state_class(string $state): string {
    switch ($state) {
        case 'conflict':
            return 'proctoring-certificate-conflict';
        case 'held':
            return 'proctoring-certificate-held';
        case 'withheld':
            return 'proctoring-certificate-withheld';
        case 'released':
            return 'proctoring-certificate-released';
        case 'issued':
            return 'proctoring-certificate-issued';
        default:
            return '';
    }
}

/**
 * Decide whether AI image review should be enqueued for an attempt at submission.
 *
 * This is a pure (database-free) decision helper so it can be exercised directly by property
 * tests and reused by the submission observer. AI review is only ever enqueued when it is
 * configured and enabled. Given that, the configured trigger mode selects when to enqueue:
 *  - 'everyattempt' -> enqueue for every proctored attempt regardless of the risk score
 *                      (Requirement 3.2).
 *  - 'threshold'    -> enqueue only when the attempt's risk score is at or above the AI-review
 *                      trigger threshold (Requirement 3.3); leave it not enqueued when the score
 *                      is below the threshold (Requirement 3.4).
 *
 * @param bool $configured Whether AI image review is configured and enabled.
 * @param string $mode The configured trigger mode ('everyattempt' or 'threshold').
 * @param int $score The attempt's computed risk score.
 * @param int $triggerthreshold The AI-review trigger threshold.
 * @return bool True when AI image review should be enqueued for the attempt.
 */
function quizaccess_proctoring_should_enqueue_ai_review(
    bool $configured,
    string $mode,
    int $score,
    int $triggerthreshold
): bool {
    return $configured && ($mode === 'everyattempt' || $score >= $triggerthreshold);
}

/**
 * Choose the certificate/grade date for a released hold: always the exam completion date.
 *
 * This is a pure (database-free) decision helper so it can be exercised directly by property
 * tests and reused by the hold-release path. When the attempt completion time is known
 * (`$timefinish > 0`), that completion time is always chosen; otherwise the provided fallback
 * (e.g. the report log timemodified) is used. The choice is independent of any delay between
 * exam completion and hold release (Requirements 5.1, 5.2).
 *
 * @param int $timefinish Attempt completion time (unix ts), or 0 when unknown.
 * @param int $fallback Fallback completion time (e.g. report timemodified), or 0.
 * @return int Chosen date (unix ts).
 */
function quizaccess_proctoring_certificate_date_for_release(int $timefinish, int $fallback): int {
    return $timefinish > 0 ? $timefinish : $fallback;
}

/**
 * Map a requested sort key and direction to a safe ORDER BY fragment for the proctoring report.
 *
 * This is a pure (database-free) decision helper so it can be exercised directly by property
 * tests and reused by the report. It NEVER interpolates raw user input into SQL: the requested
 * sort key is looked up in a fixed allowlist of sortable report columns and the direction is
 * normalised to one of two literals ('ASC' or 'DESC'). Any unrecognised sort key or direction
 * falls back to the newest-first default (`timemodified DESC`), satisfying the "default newest to
 * oldest" behaviour (Requirement 13.1) while the allowlist enables per-column sorting
 * (Requirement 13.2).
 *
 * Allowlisted sort keys map to columns exposed by the per-quiz report query (see report.php):
 *  - 'name'       -> student name (last name, then first name).
 *  - 'lastname'   -> surname, then first name - the grade report's "Surname / First name" sort,
 *                    which reviewers use to spot duplicate accounts.
 *  - 'firstname'  -> first name, then surname.
 *  - 'email'      -> email address, the identifier staff treat as unique.
 *  - 'date'       -> attempt/report activity time (`timemodified`).
 *  - 'risk'       -> computed risk score (`riskscore`).
 *  - 'violations' -> scored findings, then the suspicious event count behind them.
 *  - 'score'      -> the attempt's own grade (`score`).
 *  - 'accountage' -> the account's age when the attempt started (`accountage`); ascending lists
 *                    the oldest account first.
 *
 * @param string $sort Requested sort key.
 * @param string $dir Requested direction ('asc' or 'desc'); anything else defaults to descending.
 * @return string Safe ORDER BY fragment drawn from a fixed allowlist (never raw user SQL).
 */
function quizaccess_proctoring_report_order_by(string $sort, string $dir): string {
    // Fixed allowlist mapping a sort key to one or more real report columns. No user-supplied
    // text ever reaches the returned fragment, so this cannot be used for SQL injection.
    $columns = [
        'name' => ['lastname', 'firstname'],
        'lastname' => ['lastname', 'firstname'],
        'firstname' => ['firstname', 'lastname'],
        'email' => ['email'],
        'date' => ['timemodified'],
        'risk' => ['riskscore'],
        'violations' => ['findingcount', 'eventcount'],
        'score' => ['score'],
        'accountage' => ['accountage'],
    ];

    // Newest-first default used for unknown/blank sort keys (Requirement 13.1).
    $default = 'timemodified DESC';

    $sortkey = strtolower(trim($sort));
    if (!isset($columns[$sortkey])) {
        return $default;
    }

    // Only two literal directions are ever emitted; default to descending.
    $direction = (strtolower(trim($dir)) === 'asc') ? 'ASC' : 'DESC';

    $fragments = [];
    foreach ($columns[$sortkey] as $column) {
        $fragments[] = $column . ' ' . $direction;
    }

    return implode(', ', $fragments);
}

/**
 * Whether a name matches the selected first-name/last-name initial filter.
 *
 * Pure decision helper backing the report's A–Z initial-bar filter (Requirement 13.3). It is kept
 * database-free so it can be exercised directly by property tests. A blank initial means "all",
 * so passing '' for both initials includes every name.
 *
 * Matching is case-insensitive and multibyte-safe: comparison uses \core_text::strtolower() and
 * \core_text::substr() so non-Latin and mixed-case names (e.g. accented or CJK characters) are
 * compared correctly rather than by raw byte prefix.
 *
 * @param string $firstname Student's first name.
 * @param string $lastname Student's last name.
 * @param string $firstinitial Selected first-name initial, or '' for all.
 * @param string $lastinitial Selected last-name initial, or '' for all.
 * @return bool True iff the first name matches the first initial (or it is blank) AND the last
 *              name matches the last initial (or it is blank).
 */
function quizaccess_proctoring_name_matches_initials(
    string $firstname, string $lastname, string $firstinitial, string $lastinitial): bool {

    return quizaccess_proctoring_name_part_matches_initial($firstname, $firstinitial)
        && quizaccess_proctoring_name_part_matches_initial($lastname, $lastinitial);
}

/**
 * Whether a single name part matches a selected initial, case-insensitively and multibyte-safe.
 *
 * A blank initial ('' after trimming) matches everything ("all"). Otherwise the first character of
 * the name is compared to the first character of the initial using lower-cased, multibyte-aware
 * substrings so accented and non-Latin characters compare correctly.
 *
 * @param string $name The name part (first or last name).
 * @param string $initial The selected initial, or '' for all.
 * @return bool True iff the initial is blank or the name starts with it (case-insensitively).
 */
function quizaccess_proctoring_name_part_matches_initial(string $name, string $initial): bool {
    // A blank initial means "all", so every name matches.
    if (trim($initial) === '') {
        return true;
    }

    // Compare the first character of each, lower-cased for case-insensitivity and using
    // \core_text so multibyte (non-Latin/accented) characters are handled correctly.
    $nameinitial = \core_text::strtolower(\core_text::substr($name, 0, 1));
    $wanted = \core_text::strtolower(\core_text::substr($initial, 0, 1));

    return $nameinitial === $wanted;
}

/**
 * Map an identity/name-mismatch flag to the localized "Yes"/"No" string for the report.
 *
 * Pure decision helper backing the report's Identity Mismatch column (Requirement 18.2). It always
 * returns exactly the localized core "Yes" (`get_string('yes')`) when a mismatch is present and
 * exactly the localized core "No" (`get_string('no')`) otherwise — never a blank value and never a
 * raw stored flag. The mismatch flag can arrive in many shapes (bool, int, float, numeric string,
 * word such as 'yes'/'no', null or ''), so truthiness is decided by
 * quizaccess_proctoring_mismatch_flag_is_present() rather than a naive cast.
 *
 * @param mixed $flag The identity/name-mismatch flag (any type/shape).
 * @return string The localized "Yes" when a mismatch is present, otherwise the localized "No".
 */
function quizaccess_proctoring_identity_mismatch_label($flag): string {
    return quizaccess_proctoring_mismatch_flag_is_present($flag)
        ? get_string('yes')
        : get_string('no');
}

/**
 * Whether an identity/name-mismatch flag represents a mismatch being present.
 *
 * Decides truthiness across the mixed shapes the flag can take, so the report never treats a
 * "not present" value (0, false, '', null, '0', 'no', 'false', 'n', 'off') as a mismatch and never
 * treats a "present" value (1, true, '1', 'yes', 'true', 'y', 'on', any other non-empty token or
 * non-zero number) as absent. Kept database-free so it can be exercised directly by property tests.
 *
 * @param mixed $flag The identity/name-mismatch flag (any type/shape).
 * @return bool True iff the flag indicates a mismatch is present.
 */
function quizaccess_proctoring_mismatch_flag_is_present($flag): bool {
    // Null and booleans map directly.
    if ($flag === null) {
        return false;
    }
    if (is_bool($flag)) {
        return $flag;
    }

    // Numeric values: any non-zero number is a mismatch.
    if (is_int($flag) || is_float($flag)) {
        return (float) $flag !== 0.0;
    }

    if (is_string($flag)) {
        $normalized = \core_text::strtolower(trim($flag));

        // Blank means "not present".
        if ($normalized === '') {
            return false;
        }

        // Explicit "not present" tokens.
        $falsy = ['0', 'no', 'false', 'n', 'off'];
        if (in_array($normalized, $falsy, true)) {
            return false;
        }

        // Numeric strings: zero is not present, anything else is.
        if (is_numeric($normalized)) {
            return (float) $normalized !== 0.0;
        }

        // Any other non-empty token (e.g. 'yes', 'true', 'y') indicates a mismatch.
        return true;
    }

    // Arrays/objects/other shapes: treat a non-empty value as a mismatch.
    return !empty($flag);
}

/**
 * Automatically release active risk holds whose review window has expired.
 *
 * Expired active holds are only released when their risk score is strictly below the configured
 * risk review ceiling (see {@see quizaccess_proctoring_get_risk_review_ceiling()}). When the
 * ceiling is disabled (a value greater than 100) the score predicate is omitted so every expired
 * active hold is released, preserving the prior behavior.
 *
 * Holds retained because their risk score is at or above the ceiling are annotated once with the
 * risk score that blocked auto-release ({@see autoreleaseblockedscore}) and the reason
 * ({@see autoreleaseblockedreason} = 'riskceiling'). The annotation pass is idempotent: a hold is
 * only annotated while its reason is still unset, so repeated task runs do not overwrite an
 * existing annotation.
 *
 * @param int $limit Maximum holds to release in one task run.
 * @return array{released: int, annotated: int} Number of holds released and number of ceiling-blocked
 *                                               holds newly annotated.
 */
function quizaccess_proctoring_auto_release_expired_risk_holds(int $limit = 100): array {
    global $DB;

    $days = quizaccess_proctoring_get_risk_review_auto_release_days();
    if ($days <= 0) {
        return ['released' => 0, 'annotated' => 0];
    }

    $limit = max(1, min(500, $limit));
    $cutoff = time() - ($days * DAYSECS);
    $ceiling = quizaccess_proctoring_get_risk_review_ceiling();
    // The ceiling is disabled only when no achievable score can reach it. With the score cap
    // disabled, stored scores can exceed 100, so the comparison uses the configuration-aware
    // maximum rather than a hardcoded 100.
    $ceilingenabled = ($ceiling <= \quizaccess_proctoring\local\risk_calculator::max_possible_score());

    // Select expired active holds to release. When the ceiling is enabled, only holds whose risk
    // score is strictly below the ceiling are releasable; when disabled, the predicate is omitted.
    $select = 'status = :status AND timecreated > 0 AND timecreated <= :cutoff';
    $params = [
        'status' => QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE,
        'cutoff' => $cutoff,
    ];
    if ($ceilingenabled) {
        $select .= ' AND riskscore < :ceiling';
        $params['ceiling'] = $ceiling;
    }

    $holds = $DB->get_records_select(
        'quizaccess_proctoring_risk_holds',
        $select,
        $params,
        'timecreated ASC, id ASC',
        '*',
        0,
        $limit
    );

    $released = 0;
    foreach ($holds as $hold) {
        if (quizaccess_proctoring_release_risk_hold((int)$hold->id, 0, true)) {
            $released++;
        }
    }

    // Idempotent annotation pass: record why ceiling-blocked holds were retained. Only holds whose
    // reason is still unset are annotated, so repeated task runs leave existing annotations intact.
    $annotated = 0;
    if ($ceilingenabled) {
        $retained = $DB->get_records_select(
            'quizaccess_proctoring_risk_holds',
            'status = :status AND timecreated > 0 AND timecreated <= :cutoff AND riskscore >= :ceiling '
                . 'AND (autoreleaseblockedreason IS NULL OR autoreleaseblockedreason = :empty)',
            [
                'status' => QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE,
                'cutoff' => $cutoff,
                'ceiling' => $ceiling,
                'empty' => '',
            ],
            'timecreated ASC, id ASC',
            'id, riskscore, timemodified',
            0,
            $limit
        );

        $now = time();
        foreach ($retained as $hold) {
            $DB->update_record('quizaccess_proctoring_risk_holds', (object)[
                'id' => $hold->id,
                'autoreleaseblockedscore' => (int)$hold->riskscore,
                'autoreleaseblockedreason' => 'riskceiling',
                'timemodified' => $now,
            ]);
            $annotated++;
        }
    }

    return ['released' => $released, 'annotated' => $annotated];
}

/**
 * Confirm a proctoring violation and keep the quiz grade held at zero.
 *
 * @param int $holdid Hold id.
 * @param int $reviewerid Reviewer user id.
 * @return bool True when confirmed or already confirmed.
 */
function quizaccess_proctoring_confirm_risk_hold(int $holdid, int $reviewerid): bool {
    return quizaccess_proctoring_with_risk_hold_lock($holdid, function () use ($holdid, $reviewerid) {
        return quizaccess_proctoring_confirm_risk_hold_locked($holdid, $reviewerid);
    });
}

/**
 * Confirm a proctoring violation; the caller holds the hold's lock.
 *
 * @param int $holdid Hold id.
 * @param int $reviewerid Reviewer user id.
 * @return bool True when confirmed or already confirmed.
 */
function quizaccess_proctoring_confirm_risk_hold_locked(int $holdid, int $reviewerid): bool {
    global $DB;

    $hold = $DB->get_record('quizaccess_proctoring_risk_holds', ['id' => $holdid], '*', MUST_EXIST);
    if ((int)$hold->status === QUIZACCESS_PROCTORING_RISK_HOLD_CONFIRMED) {
        return true;
    }
    if ((int)$hold->status !== QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE) {
        return false;
    }

    $now = time();
    $transaction = $DB->start_delegated_transaction();
    $hold->status = QUIZACCESS_PROCTORING_RISK_HOLD_CONFIRMED;
    $hold->reviewerid = $reviewerid;
    $hold->timereviewed = $now;
    $hold->timemodified = $now;
    $DB->update_record('quizaccess_proctoring_risk_holds', $hold);

    // The confirmed attempt now scores zero for good; the quiz's grading method decides the
    // grade from the student's other attempts, so a later honest attempt still counts.
    \quizaccess_proctoring\local\risk_hold_enforcer::enforce((int)$hold->quizinstance, (int)$hold->userid);
    $transaction->allow_commit();

    if (quizaccess_proctoring_should_notify_hold_decision(false)) {
        quizaccess_proctoring_notify_hold_decision($hold, 'confirmed');
    }

    return true;
}

/**
 * Determine whether students should be notified of a grade-hold decision.
 *
 * @param bool $isautorelease True when the decision is an automatic release.
 * @return bool True when a student notification should be sent.
 */
function quizaccess_proctoring_should_notify_hold_decision(bool $isautorelease): bool {
    $enabled = get_config('quizaccess_proctoring', 'holddecisionnotify');
    $enabled = $enabled === false ? true : (int)$enabled === 1;
    if (!$enabled) {
        return false;
    }
    if ($isautorelease) {
        $autoenabled = get_config('quizaccess_proctoring', 'holddecisionnotifyautorelease');
        return $autoenabled === false ? true : (int)$autoenabled === 1;
    }
    return true;
}

/**
 * Notify a student that the grade hold on their proctored attempt has been reviewed.
 *
 * @param stdClass $hold Risk hold record.
 * @param string $decision Either 'released', 'confirmed' or 'autofailed'.
 * @return void
 */
function quizaccess_proctoring_notify_hold_decision(stdClass $hold, string $decision): void {
    global $DB;

    if (!in_array($decision, ['held', 'released', 'confirmed', 'autofailed'], true)) {
        return;
    }

    $user = \core_user::get_user((int)$hold->userid);
    if (!$user || isguestuser($user) || !\core_user::is_real_user($user->id)) {
        return;
    }

    // This also runs from the auto-release cron, where there is no page context. format_string()
    // throws without an explicit context when $PAGE->context is unset, so pass one explicitly and
    // wrap the whole body so a notification failure can never break the grade action or the task.
    try {
        $cm = get_coursemodule_from_id('quiz', $hold->quizid, $hold->courseid, false, IGNORE_MISSING);
        if ($cm) {
            $context = context_module::instance($cm->id);
        } else {
            $context = context_course::instance((int)$hold->courseid, IGNORE_MISSING) ?: context_system::instance();
        }
        $stringoptions = ['context' => $context];

        $coursename = (string)$DB->get_field('course', 'fullname', ['id' => $hold->courseid]);
        $a = (object)[
            'quiz' => $cm ? format_string($cm->name, true, $stringoptions) : '',
            'course' => format_string($coursename, true, $stringoptions),
        ];
        if ($decision === 'held') {
            // The held notice says how long the review normally takes, when a window is set.
            $days = quizaccess_proctoring_get_risk_review_auto_release_days();
            $a->window = $days > 0
                ? get_string('message:heldwindow', 'quizaccess_proctoring', $days)
                : '';
        }
        $a->questions = \quizaccess_proctoring\local\support_contact::questions_sentence();

        // The wording Student Affairs set in Moodle, where they changed it (CPIT-512).
        $texts = \quizaccess_proctoring\local\message_texts::class;
        $student = $texts::student_values($user);
        // An exam on a proctoring profile uses that profile's wording, where it has its own.
        $profileid = $cm ? $texts::profile_for_cm((int)$cm->id) : 0;
        $subject = $texts::get('message:' . $decision . 'subject', $a, null, $student, $profileid);
        $body = $texts::get('message:' . $decision . 'body', $a, null, $student, $profileid);
        if (
            $decision === 'autofailed'
                && \quizaccess_proctoring\local\face_strikes::ended((int)$hold->attemptid, (int)$hold->userid)
        ) {
            // Failed because the face kept leaving the frame, not for a risk score (CPIT-510).
            $body = $texts::get('message:facestrikesautofailedbody', $a, null, $student, $profileid);
        }

        $message = new \core\message\message();
        $message->component = 'quizaccess_proctoring';
        $message->name = $decision === 'held' ? 'holdcreated' : 'holddecision';
        $message->courseid = (int)$hold->courseid;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $subject;
        $message->fullmessage = $body;
        $message->fullmessageformat = FORMAT_PLAIN;
        // Escaped, with links and line breaks: the wording may come from staff (CPIT-512).
        $message->fullmessagehtml = $texts::html($body);
        $message->smallmessage = $subject;
        $message->notification = 1;
        // The quiz the notification is about, so the per-student report can list what this
        // student was sent (CPIT-481). The contexturl below carries the same quiz, but only
        // while the course module still exists.
        $message->customdata = [
            'cmid' => (int)$hold->quizid,
            'courseid' => (int)$hold->courseid,
            'attemptid' => (int)$hold->attemptid,
            'decision' => $decision,
        ];
        // Students reply to hold notices too, so point Reply-To at the staffed address
        // instead of leaving replies to hit noreply.
        $contact = \quizaccess_proctoring\local\support_contact::address();
        if ($contact !== '') {
            $message->replyto = $contact;
            $message->replytoname = \quizaccess_proctoring\local\support_contact::name();
        }
        if ($cm) {
            $message->contexturl = (new moodle_url('/mod/quiz/view.php', ['id' => $cm->id]))->out(false);
            $message->contexturlname = $a->quiz;
        }

        $messageid = message_send($message);

        // The plugin's own record of the send (CPIT-481). Moodle's notifications table is not an
        // archive - the "Delete read notifications" cleanup removes read rows after the site's
        // retention period - so the per-student report reads this row, which keeps the words that
        // were sent for as long as the attempt's other proctoring records (PR #64 review).
        if ($messageid) {
            $DB->insert_record('quizaccess_proctoring_events', (object)[
                'courseid' => (int)$hold->courseid,
                'quizid' => (int)$hold->quizid,
                'userid' => (int)$hold->userid,
                'attemptid' => (int)$hold->attemptid,
                'reportid' => 0,
                'eventtype' => 'notification_sent',
                'eventdetail' => json_encode([
                    'decision' => $decision,
                    'subject' => $subject,
                    'body' => $body,
                    'notificationid' => (int)$messageid,
                ]),
                'timemodified' => time(),
            ]);
        }
    } catch (\Throwable $e) {
        debugging(
            'Unable to send Saylor Proctored Quiz hold decision notification: ' . $e->getMessage(),
            DEBUG_DEVELOPER
        );
    }
}

/**
 * Execute queued AI image review tasks.
 *
 * @param int $limit Maximum reviews to process.
 * @return void
 */
function quizaccess_proctoring_execute_ai_review_task(int $limit = 3): void {
    global $DB;

    $settings = quizaccess_proctoring_get_ai_review_settings();
    if (!quizaccess_proctoring_ai_review_configured($settings)) {
        mtrace('Saylor Proctored Quiz AI image review is disabled or missing provider settings.');
        return;
    }

    $reviews = $DB->get_records(
        'quizaccess_proctoring_ai_reviews',
        ['status' => QUIZACCESS_PROCTORING_AI_REVIEW_QUEUED],
        'timecreated ASC',
        '*',
        0,
        max(1, $limit)
    );

    if (!$reviews) {
        mtrace('No Saylor Proctored Quiz AI image reviews queued.');
        return;
    }

    foreach ($reviews as $review) {
        quizaccess_proctoring_process_ai_review($review, $settings);
    }
}

/**
 * Process one AI image review record.
 *
 * @param stdClass $review AI review row.
 * @param array $settings Normalized AI review settings.
 * @return void
 */
function quizaccess_proctoring_process_ai_review(stdClass $review, array $settings): void {
    global $DB;

    $now = time();
    $review->status = QUIZACCESS_PROCTORING_AI_REVIEW_PROCESSING;
    $review->timemodified = $now;
    $DB->update_record('quizaccess_proctoring_ai_reviews', $review);

    try {
        $images = quizaccess_proctoring_collect_ai_review_images($review, (int)$settings['maximages'], $settings);
        if (empty($images)) {
            throw new moodle_exception('aireview:noimages', 'quizaccess_proctoring');
        }

        $result = quizaccess_proctoring_call_ai_review_provider((string)$settings['provider'], $review, $images, $settings);
        if (empty($result)) {
            throw new moodle_exception('aireview:providerempty', 'quizaccess_proctoring');
        }

        $review->reviewscore = max(0, min(100, (int)($result['review_score'] ?? 0)));
        $review->decision = substr((string)($result['decision'] ?? 'inconclusive'), 0, 40);
        $review->summary = substr((string)($result['summary'] ?? ''), 0, 4000);
        $review->evidence = json_encode(array_slice((array)($result['evidence'] ?? []), 0, 8));
        $review->rawresponse = json_encode($result);
        $review->errormessage = '';
        $review->status = QUIZACCESS_PROCTORING_AI_REVIEW_COMPLETE;
        $review->timereviewed = time();
        $review->timemodified = $review->timereviewed;
        $DB->update_record('quizaccess_proctoring_ai_reviews', $review);

        mtrace('Completed AI image review id ' . $review->id . ' with score ' . $review->reviewscore . '.');

        // The verdict was saved; a confirmed event review now also scores (CPIT-483), and this
        // review ran after the submission-time hold check, so re-evaluate - otherwise two
        // identical attempts get different grade-release treatment depending on whether cron
        // processed the review before or after submission (Codex review). Its own failures are
        // logged, never allowed to mark a completed review as failed.
        if ((string)$review->reviewtype === 'event' && (string)$review->decision === 'highly_suspicious') {
            quizaccess_proctoring_reevaluate_hold_after_event_review($review);
        }
    } catch (Throwable $e) {
        $review->status = QUIZACCESS_PROCTORING_AI_REVIEW_FAILED;
        $review->errormessage = substr($e->getMessage(), 0, 2000);
        $review->timemodified = time();
        $DB->update_record('quizaccess_proctoring_ai_reviews', $review);
        mtrace('AI image review failed for id ' . $review->id . ': ' . $e->getMessage());
    }
}

/**
 * Re-evaluate an attempt's hold after an event AI review confirmed a capture (CPIT-483).
 *
 * Event reviews complete in cron, after the submission-time hold check has run, so the points
 * the confirmed verdict adds could cross the hold threshold with nothing acting on it. This
 * applies only the review-only policy - it can create a hold for a reviewer, never an automatic
 * failure, since the confirmed-review factor is excluded from the auto-fail score by design.
 * A decided hold (released, confirmed or auto-failed) is left exactly as the reviewer or the
 * earlier check left it; an active hold only has its stored score refreshed, since the
 * automatic-release ceiling reads it, without resetting the review window or re-notifying.
 *
 * @param stdClass $review Completed event-level AI review row.
 */
function quizaccess_proctoring_reevaluate_hold_after_event_review(stdClass $review): void {
    global $DB;

    try {
        $attemptid = (int)$review->attemptid;
        if (
            $attemptid <= 0
            || !\quizaccess_proctoring\local\risk_calculator::factor_enabled('aireviewconfirmed', (int)$review->quizid)
        ) {
            return;
        }
        // Only a finished attempt: event reviews are queued during the attempt, so this can run
        // while the student is still answering - and a hold empties and locks their grade and
        // tells them their result is withheld, which must never predate the result. An attempt
        // still in progress gets the ordinary submission-time check, which sees this verdict
        // (Codex review).
        $state = $DB->get_field('quiz_attempts', 'state', ['id' => $attemptid]);
        if ($state !== 'finished') {
            return;
        }
        $holds = $DB->get_records('quizaccess_proctoring_risk_holds', [
            'quizid' => (int)$review->quizid,
            'userid' => (int)$review->userid,
            'attemptid' => $attemptid,
        ]);
        $activehold = null;
        foreach ($holds as $hold) {
            if ((int)$hold->status !== QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE) {
                // A decided hold stays exactly as the reviewer or the earlier check left it.
                return;
            }
            $activehold = $hold;
        }
        $reportid = (int)$review->reportid;
        if ($reportid <= 0 && $activehold) {
            $reportid = (int)$activehold->reportid;
        }
        if ($reportid <= 0) {
            $reports = $DB->get_records('quizaccess_proctoring_logs', [
                'courseid' => (int)$review->courseid,
                'quizid' => (int)$review->quizid,
                'userid' => (int)$review->userid,
                'status' => $attemptid,
                'deletionprogress' => 0,
            ], 'id ASC', 'id', 0, 1);
            if (!$reports) {
                return;
            }
            $reportid = (int)reset($reports)->id;
        }
        if ($activehold) {
            // The hold already exists; the late verdict only refreshes its stored score, which
            // the automatic-release ceiling reads - an attempt held at 80 that gains confirmed
            // AI evidence must not auto-release under a ceiling of 90 just because the review
            // finished after submission (Codex review). The review window is not reset and no
            // notice is re-sent. The write runs under the hold's own lock and re-reads the row
            // there: a reviewer deciding the hold mid-calculation must win, and only the score
            // fields are written so a decision can never be overwritten back to active.
            $risk = quizaccess_proctoring_calculate_attempt_risk(
                (int)$review->courseid,
                (int)$review->quizid,
                (int)$review->userid,
                $reportid
            );
            quizaccess_proctoring_with_risk_hold_lock((int)$activehold->id, function() use ($DB, $activehold, $risk) {
                $current = $DB->get_record('quizaccess_proctoring_risk_holds', ['id' => $activehold->id]);
                if (!$current || (int)$current->status !== QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE
                        || (int)$risk['score'] <= (int)$current->riskscore) {
                    return true;
                }
                $DB->update_record('quizaccess_proctoring_risk_holds', (object)[
                    'id' => (int)$current->id,
                    'riskscore' => (int)$risk['score'],
                    'timemodified' => time(),
                ]);
                return true;
            });
            return;
        }
        $risksettings = quizaccess_proctoring_get_effective_risk_review_settings((int)$review->quizid);
        $risklockoutenabled = quizaccess_proctoring_get_cheating_lockout_days() > 0 &&
            (int)$risksettings['mode'] !== QUIZACCESS_PROCTORING_RISK_ACTION_DISABLED;
        if (empty($risksettings['enabled']) && !$risklockoutenabled) {
            return;
        }
        $risk = quizaccess_proctoring_calculate_attempt_risk(
            (int)$review->courseid,
            (int)$review->quizid,
            (int)$review->userid,
            $reportid
        );
        if ((int)$risk['score'] < (int)$risksettings['threshold']) {
            return;
        }
        // Create under the same student lock the submission path holds, and recheck every hold
        // status inside it: a submission processed during this calculation can have decided the
        // attempt already - auto-failed it, even - and a second active hold beside a terminal
        // decision would re-withhold a decided grade (Codex review). The lock is reentrant, so
        // apply_risk_hold taking it again is harmless.
        $quizinstance = (int)$DB->get_field('course_modules', 'instance', ['id' => (int)$review->quizid]);
        \quizaccess_proctoring\local\risk_hold_enforcer::with_lock(
            $quizinstance,
            (int)$review->userid,
            function() use ($DB, $review, $attemptid, $reportid, $risk, $risksettings) {
                $holds = $DB->get_records('quizaccess_proctoring_risk_holds', [
                    'quizid' => (int)$review->quizid,
                    'userid' => (int)$review->userid,
                    'attemptid' => $attemptid,
                ]);
                foreach ($holds as $hold) {
                    if ((int)$hold->status !== QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE) {
                        return true;
                    }
                }
                // No hold, or an active one that apply_risk_hold refreshes (never lowering it).
                quizaccess_proctoring_apply_risk_hold(
                    (int)$review->courseid,
                    (int)$review->quizid,
                    (int)$review->userid,
                    $attemptid,
                    $reportid,
                    (int)$risk['score'],
                    (int)$risksettings['threshold']
                );
                mtrace('AI review ' . $review->id . ' pushed attempt ' . $attemptid
                    . ' over the hold threshold; held for review.');
                return true;
            }
        );
    } catch (Throwable $e) {
        quizaccess_proctoring_log_failure('re-evaluating the hold after AI review ' . (int)$review->id, $e);
    }
}

/**
 * Call one configured AI review provider.
 *
 * @param string $provider Provider key.
 * @param stdClass $review AI review row-like object.
 * @param array $images Image data rows.
 * @param array $settings Normalized AI review settings.
 * @return array|null Parsed structured result.
 */
function quizaccess_proctoring_call_ai_review_provider(
    string $provider,
    stdClass $review,
    array $images,
    array $settings
): ?array {
    $settings['provider'] = $provider;

    switch ($provider) {
        case 'anthropic':
            return quizaccess_proctoring_call_anthropic_image_review($review, $images, $settings);
        case 'compatible':
            return quizaccess_proctoring_call_openai_compatible_image_review($review, $images, $settings);
        case 'openai':
            return quizaccess_proctoring_call_openai_image_review($review, $images, $settings);
        default:
            throw new moodle_exception('aireview:providerempty', 'quizaccess_proctoring');
    }
}

/**
 * Collect representative screenshots and webcam captures for AI review.
 *
 * @param stdClass $review AI review row.
 * @param int $maximages Maximum image count.
 * @param array|null $settings Optional normalized AI review settings.
 * @return array Image data rows.
 */
function quizaccess_proctoring_collect_ai_review_images(
    stdClass $review,
    int $maximages,
    ?array $settings = null
): array {
    global $DB;

    $maximages = max(1, min(12, $maximages));
    $settings = $settings ?? quizaccess_proctoring_get_ai_review_settings();
    $images = [];
    $attemptid = (int)$review->attemptid;
    $eventid = (int)($review->eventid ?? 0);

    if ($eventid > 0 || (string)($review->reviewtype ?? '') === 'event') {
        if ((string)($settings['desktopmode'] ?? 'threshold') === 'off') {
            return [];
        }

        $event = $DB->get_record(
            'quizaccess_proctoring_events',
            ['id' => $eventid],
            'id, eventtype, screenshoturl, timemodified'
        );
        if (
            !$event || empty($event->screenshoturl) || in_array(
                (string)$event->eventtype,
                \quizaccess_proctoring\local\monitoring_coverage::NEUTRAL_EVENTS,
                true
            )
        ) {
            return [];
        }

        $dataurl = quizaccess_proctoring_url_to_data_url((string)$event->screenshoturl);
        if (!$dataurl) {
            return [];
        }

        return [[
            'label' => get_string('aireview:imageevent', 'quizaccess_proctoring', (object)[
                'eventtype' => quizaccess_proctoring_get_readable_ai_event_type((string)$event->eventtype),
                'time' => userdate((int)$event->timemodified),
            ]),
            'dataurl' => $dataurl,
        ]];
    }

    if ((string)($settings['desktopmode'] ?? 'threshold') !== 'off') {
        [$neutralsql, $neutralparams] = $DB->get_in_or_equal(
            \quizaccess_proctoring\local\monitoring_coverage::NEUTRAL_EVENTS,
            SQL_PARAMS_NAMED,
            'neutral',
            false
        );
        $eventwhere = "courseid = :courseid AND quizid = :quizid AND userid = :userid
            AND COALESCE(screenshoturl, '') <> '' AND eventtype {$neutralsql}";
        $eventparams = [
            'courseid' => (int)$review->courseid,
            'quizid' => (int)$review->quizid,
            'userid' => (int)$review->userid,
        ] + $neutralparams;
        if ($attemptid > 0) {
            $eventwhere .= ' AND attemptid = :attemptid';
            $eventparams['attemptid'] = $attemptid;
        } else if ((int)$review->reportid > 0) {
            $eventwhere .= ' AND reportid = :reportid';
            $eventparams['reportid'] = (int)$review->reportid;
        }

        $events = $DB->get_records_select(
            'quizaccess_proctoring_events',
            $eventwhere,
            $eventparams,
            "CASE WHEN eventtype = 'possible_ai_tool' THEN 0 ELSE 1 END, timemodified DESC",
            'id, eventtype, screenshoturl, timemodified',
            0,
            $maximages
        );

        foreach ($events as $event) {
            $dataurl = quizaccess_proctoring_url_to_data_url((string)$event->screenshoturl);
            if (!$dataurl) {
                continue;
            }
            $images[] = [
                'label' => get_string('aireview:imageevent', 'quizaccess_proctoring', (object)[
                    'eventtype' => quizaccess_proctoring_get_readable_ai_event_type((string)$event->eventtype),
                    'time' => userdate((int)$event->timemodified),
                ]),
                'dataurl' => $dataurl,
            ];
            if (count($images) >= $maximages) {
                return $images;
            }
        }
    }

    $remaining = $maximages - count($images);
    if ($remaining <= 0) {
        return $images;
    }

    $logwhere = "courseid = :courseid AND quizid = :quizid AND userid = :userid
        AND deletionprogress = :deletionprogress AND COALESCE(webcampicture, '') <> ''";
    $logparams = [
        'courseid' => (int)$review->courseid,
        'quizid' => (int)$review->quizid,
        'userid' => (int)$review->userid,
        'deletionprogress' => 0,
    ];
    if ($attemptid > 0) {
        $logwhere .= ' AND status = :attemptid';
        $logparams['attemptid'] = $attemptid;
    } else if ((int)$review->reportid > 0) {
        $logwhere .= ' AND id = :reportid';
        $logparams['reportid'] = (int)$review->reportid;
    }

    $logs = $DB->get_records_select(
        'quizaccess_proctoring_logs',
        $logwhere,
        $logparams,
        'timemodified ASC',
        'id, webcampicture, awsscore, awsflag, timemodified',
        0,
        max($remaining * 3, $remaining)
    );
    $logs = quizaccess_proctoring_sample_records(array_values($logs), $remaining);

    foreach ($logs as $log) {
        $dataurl = quizaccess_proctoring_url_to_data_url((string)$log->webcampicture);
        if (!$dataurl) {
            continue;
        }
        $images[] = [
            'label' => get_string('aireview:imagewebcam', 'quizaccess_proctoring', (object)[
                'time' => userdate((int)$log->timemodified),
                'facematchstatus' => quizaccess_proctoring_get_face_match_status_label(
                    (int)$log->awsflag,
                    (int)$log->awsscore
                ),
            ]),
            'dataurl' => $dataurl,
        ];
        if (count($images) >= $maximages) {
            break;
        }
    }

    return $images;
}

/**
 * Return first, middle, and last records when a set is larger than the limit.
 *
 * @param array $records Ordered records.
 * @param int $limit Maximum records.
 * @return array Sampled records.
 */
function quizaccess_proctoring_sample_records(array $records, int $limit): array {
    $count = count($records);
    if ($count <= $limit) {
        return $records;
    }

    $sampled = [];
    for ($i = 0; $i < $limit; $i++) {
        $index = (int)round($i * (($count - 1) / max(1, $limit - 1)));
        $sampled[$index] = $records[$index];
    }

    return array_values($sampled);
}

/**
 * Convert an image URL into a data URL suitable for OpenAI image input.
 *
 * @param string $url Image URL.
 * @return string|null Data URL, or null when the image cannot be loaded.
 */
function quizaccess_proctoring_url_to_data_url(string $url): ?string {
    if (trim($url) === '') {
        return null;
    }
    if (strpos($url, 'data:image/') === 0) {
        $parts = quizaccess_proctoring_data_url_parts($url);
        if (!$parts) {
            return null;
        }
        $imagebytes = base64_decode($parts['data'], true);
        return $imagebytes ? quizaccess_proctoring_image_bytes_to_ai_data_url($imagebytes) : null;
    }

    $imagebytes = quizaccess_proctoring_pluginfile_url_to_bytes($url);
    if ($imagebytes === false || $imagebytes === '') {
        return null;
    }

    return quizaccess_proctoring_image_bytes_to_ai_data_url($imagebytes);
}

/**
 * Compress image bytes into a moderate-size JPEG data URL for AI review payloads.
 *
 * @param string $imagebytes Raw image bytes.
 * @return string|null Data URL, or null when the image cannot be processed.
 */
function quizaccess_proctoring_image_bytes_to_ai_data_url(string $imagebytes): ?string {
    $info = @getimagesizefromstring($imagebytes);
    $mime = $info['mime'] ?? 'image/jpeg';
    if (strpos($mime, 'image/') !== 0) {
        $mime = 'image/jpeg';
    }

    if (function_exists('imagecreatefromstring') && function_exists('imagejpeg') && !empty($info[0]) && !empty($info[1])) {
        $source = @imagecreatefromstring($imagebytes);
        if ($source) {
            $sourcewidth = (int)$info[0];
            $sourceheight = (int)$info[1];
            $maxdimension = 1280;
            $scale = min(1, $maxdimension / max($sourcewidth, $sourceheight));
            $targetwidth = max(1, (int)round($sourcewidth * $scale));
            $targetheight = max(1, (int)round($sourceheight * $scale));
            $target = imagecreatetruecolor($targetwidth, $targetheight);
            if ($target) {
                $white = imagecolorallocate($target, 255, 255, 255);
                imagefilledrectangle($target, 0, 0, $targetwidth, $targetheight, $white);
                imagecopyresampled(
                    $target,
                    $source,
                    0,
                    0,
                    0,
                    0,
                    $targetwidth,
                    $targetheight,
                    $sourcewidth,
                    $sourceheight
                );
                ob_start();
                imagejpeg($target, null, 72);
                $compressed = (string)ob_get_clean();
                imagedestroy($target);
                imagedestroy($source);
                if ($compressed !== '') {
                    return 'data:image/jpeg;base64,' . base64_encode($compressed);
                }
            } else {
                imagedestroy($source);
            }
        }
    }

    return 'data:' . $mime . ';base64,' . base64_encode($imagebytes);
}

/**
 * Get a readable event type for the AI prompt.
 *
 * @param string $eventtype Event type.
 * @return string Human-readable event type.
 */
function quizaccess_proctoring_get_readable_ai_event_type(string $eventtype): string {
    $key = 'eventtype:' . $eventtype;
    if (get_string_manager()->string_exists($key, 'quizaccess_proctoring')) {
        return get_string($key, 'quizaccess_proctoring');
    }

    return ucfirst(str_replace('_', ' ', $eventtype));
}

/**
 * Return compact event details for an AI prompt.
 *
 * @param string $eventdetail JSON event details.
 * @return string Readable detail string.
 */
function quizaccess_proctoring_format_ai_event_detail(string $eventdetail): string {
    $decoded = json_decode($eventdetail, true);
    if (!is_array($decoded)) {
        return substr($eventdetail, 0, 500);
    }

    $parts = [];
    foreach ($decoded as $key => $value) {
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value);
        } else if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }
        $parts[] = $key . ': ' . substr((string)$value, 0, 180);
    }

    return substr(implode('; ', $parts), 0, 700);
}

/**
 * Get the normalized JSON schema used by AI image review providers.
 *
 * @return array JSON schema array.
 */
function quizaccess_proctoring_ai_review_json_schema(): array {
    return [
        'type' => 'object',
        'additionalProperties' => false,
        'properties' => [
            'review_score' => [
                'type' => 'integer',
            ],
            'decision' => [
                'type' => 'string',
                'enum' => ['no_visual_evidence', 'inconclusive', 'highly_suspicious'],
            ],
            'cheating_likely' => [
                'type' => 'boolean',
            ],
            'summary' => [
                'type' => 'string',
            ],
            'evidence' => [
                'type' => 'array',
                'items' => ['type' => 'string'],
            ],
            'recommended_action' => [
                'type' => 'string',
                'enum' => ['release', 'manual_review', 'escalate'],
            ],
        ],
        'required' => [
            'review_score',
            'decision',
            'cheating_likely',
            'summary',
            'evidence',
            'recommended_action',
        ],
    ];
}

/**
 * Split a data URL into MIME type and base64 payload.
 *
 * @param string $dataurl Image data URL.
 * @return array|null Data URL parts, or null when malformed.
 */
function quizaccess_proctoring_data_url_parts(string $dataurl): ?array {
    if (!preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.+)$/', $dataurl, $matches)) {
        return null;
    }

    return [
        'mime' => $matches[1],
        'data' => $matches[2],
    ];
}

/**
 * Extract the first JSON object from model text.
 *
 * @param string $text Model output.
 * @return array|null Decoded JSON object.
 */
function quizaccess_proctoring_extract_json_object(string $text): ?array {
    $text = trim($text);
    if ($text === '') {
        return null;
    }

    $decoded = json_decode($text, true);
    if (is_array($decoded)) {
        return $decoded;
    }

    $start = strpos($text, '{');
    $end = strrpos($text, '}');
    if ($start === false || $end === false || $end <= $start) {
        return null;
    }

    $decoded = json_decode(substr($text, $start, $end - $start + 1), true);
    return is_array($decoded) ? $decoded : null;
}

/**
 * Build the OpenAI Responses API request for a proctoring image review.
 *
 * @param stdClass $review AI review row.
 * @param array $images Image data rows.
 * @param array $settings Normalized AI review settings.
 * @return array Request body.
 */
function quizaccess_proctoring_openai_review_payload(stdClass $review, array $images, array $settings): array {
    $content = [[
        'type' => 'input_text',
        'text' => quizaccess_proctoring_build_ai_review_prompt($review, count($images), $settings),
    ]];
    foreach ($images as $index => $image) {
        $content[] = [
            'type' => 'input_text',
            'text' => 'Image ' . ($index + 1) . ': ' . $image['label'],
        ];
        $content[] = [
            'type' => 'input_image',
            'image_url' => $image['dataurl'],
            'detail' => 'low',
        ];
    }

    $payload = [
        'model' => $settings['openaimodel'],
        'input' => [[
            'role' => 'user',
            'content' => $content,
        ]],
        'text' => [
            'format' => [
                'type' => 'json_schema',
                'name' => 'saylor_proctoring_ai_review',
                'strict' => true,
                'schema' => quizaccess_proctoring_ai_review_json_schema(),
            ],
        ],
        'max_output_tokens' => 700,
    ];

    // From GPT-5.1 on, a model can spend the 700 tokens thinking and return a verdict cut off
    // part-way, which is saved as a failed review. Turn that off. Older models reject the option.
    if (preg_match('/^gpt-(?:5\.\d|[6-9])/', $settings['openaimodel'])) {
        $payload['reasoning'] = ['effort' => 'none'];
    }

    return $payload;
}

/**
 * Call OpenAI Responses API for proctoring image review.
 *
 * @param stdClass $review AI review row.
 * @param array $images Image data rows.
 * @param array $settings Normalized AI review settings.
 * @return array|null Parsed structured result.
 */
function quizaccess_proctoring_call_openai_image_review(stdClass $review, array $images, array $settings): ?array {
    $payload = quizaccess_proctoring_openai_review_payload($review, $images, $settings);

    $curl = new curl();
    $options = [
        'CURLOPT_TIMEOUT' => 45,
        'CURLOPT_FOLLOWLOCATION' => false,
        'CURLOPT_SSL_VERIFYPEER' => true,
        'CURLOPT_SSL_VERIFYHOST' => 2,
        'CURLOPT_PROTOCOLS' => CURLPROTO_HTTPS,
        'CURLOPT_HTTPHEADER' => [
            'Authorization: Bearer ' . $settings['openaiapikey'],
            'Content-Type: application/json',
        ],
    ];
    $response = $curl->post('https://api.openai.com/v1/responses', json_encode($payload), $options);

    if ($curl->get_errno()) {
        throw new moodle_exception(
            'aireview:openaierror',
            'quizaccess_proctoring',
            '',
            'cURL error ' . $curl->get_errno()
        );
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        throw new moodle_exception('aireview:openaiinvalidjson', 'quizaccess_proctoring');
    }
    if (!empty($decoded['error']['message'])) {
        throw new moodle_exception('aireview:openaierror', 'quizaccess_proctoring', '', $decoded['error']['message']);
    }

    $outputtext = quizaccess_proctoring_extract_openai_output_text($decoded);
    $result = json_decode($outputtext, true);
    if (!is_array($result)) {
        throw new moodle_exception('aireview:openaiinvalidjson', 'quizaccess_proctoring');
    }

    return $result;
}

/**
 * Call Anthropic Claude Messages API for proctoring image review.
 *
 * @param stdClass $review AI review row.
 * @param array $images Image data rows.
 * @param array $settings Normalized AI review settings.
 * @return array|null Parsed structured result.
 */
function quizaccess_proctoring_call_anthropic_image_review(stdClass $review, array $images, array $settings): ?array {
    $content = [[
        'type' => 'text',
        'text' => quizaccess_proctoring_build_ai_review_prompt($review, count($images), $settings)
            . "\n\nUse the record_proctoring_review tool exactly once with the advisory review result.",
    ]];
    $validimages = 0;
    foreach ($images as $index => $image) {
        $parts = quizaccess_proctoring_data_url_parts((string)$image['dataurl']);
        if (!$parts) {
            continue;
        }
        $validimages++;
        $content[] = [
            'type' => 'text',
            'text' => 'Image ' . ($index + 1) . ': ' . $image['label'],
        ];
        $content[] = [
            'type' => 'image',
            'source' => [
                'type' => 'base64',
                'media_type' => $parts['mime'],
                'data' => $parts['data'],
            ],
        ];
    }
    if ($validimages === 0) {
        throw new moodle_exception('aireview:noimages', 'quizaccess_proctoring');
    }

    $payload = [
        'model' => $settings['anthropicmodel'],
        'max_tokens' => 700,
        'tools' => [[
            'name' => 'record_proctoring_review',
            'description' => 'Record the advisory proctoring image review result.',
            'input_schema' => quizaccess_proctoring_ai_review_json_schema(),
        ]],
        'tool_choice' => [
            'type' => 'tool',
            'name' => 'record_proctoring_review',
        ],
        'messages' => [[
            'role' => 'user',
            'content' => $content,
        ]],
    ];

    $curl = new curl();
    $options = [
        'CURLOPT_TIMEOUT' => 45,
        'CURLOPT_FOLLOWLOCATION' => false,
        'CURLOPT_SSL_VERIFYPEER' => true,
        'CURLOPT_SSL_VERIFYHOST' => 2,
        'CURLOPT_PROTOCOLS' => CURLPROTO_HTTPS,
        'CURLOPT_HTTPHEADER' => [
            'x-api-key: ' . $settings['anthropicapikey'],
            'anthropic-version: 2023-06-01',
            'Content-Type: application/json',
        ],
    ];
    $response = $curl->post('https://api.anthropic.com/v1/messages', json_encode($payload), $options);

    if ($curl->get_errno()) {
        throw new moodle_exception(
            'aireview:anthropicerror',
            'quizaccess_proctoring',
            '',
            'cURL error ' . $curl->get_errno()
        );
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        throw new moodle_exception('aireview:anthropicinvalidjson', 'quizaccess_proctoring');
    }
    if (!empty($decoded['error']['message'])) {
        throw new moodle_exception('aireview:anthropicerror', 'quizaccess_proctoring', '', $decoded['error']['message']);
    }

    $text = '';
    foreach ((array)($decoded['content'] ?? []) as $item) {
        if (
            ($item['type'] ?? '') === 'tool_use'
            && ($item['name'] ?? '') === 'record_proctoring_review'
            && is_array($item['input'] ?? null)
        ) {
            return $item['input'];
        }
        if (($item['type'] ?? '') === 'text' && isset($item['text']) && is_string($item['text'])) {
            $text .= "\n" . $item['text'];
        }
    }

    $result = quizaccess_proctoring_extract_json_object($text);
    if (!is_array($result)) {
        throw new moodle_exception('aireview:anthropicinvalidjson', 'quizaccess_proctoring');
    }

    return $result;
}

/**
 * Call an OpenAI-compatible chat completions endpoint for proctoring image review.
 *
 * @param stdClass $review AI review row.
 * @param array $images Image data rows.
 * @param array $settings Normalized AI review settings.
 * @return array|null Parsed structured result.
 */
function quizaccess_proctoring_call_openai_compatible_image_review(
    stdClass $review,
    array $images,
    array $settings
): ?array {
    $schema = quizaccess_proctoring_ai_review_json_schema();
    $content = [[
        'type' => 'text',
        'text' => quizaccess_proctoring_build_ai_review_prompt($review, count($images), $settings)
            . "\n\nReturn only one JSON object that matches this schema:\n"
            . json_encode($schema),
    ]];
    foreach ($images as $index => $image) {
        $content[] = [
            'type' => 'text',
            'text' => 'Image ' . ($index + 1) . ': ' . $image['label'],
        ];
        $content[] = [
            'type' => 'image_url',
            'image_url' => [
                'url' => $image['dataurl'],
            ],
        ];
    }

    $payload = [
        'model' => $settings['compatiblemodel'],
        'messages' => [[
            'role' => 'user',
            'content' => $content,
        ]],
        'max_tokens' => 700,
        'stream' => false,
    ];

    $headers = ['Content-Type: application/json'];
    if (!empty($settings['compatibleapikey'])) {
        $headers[] = 'Authorization: Bearer ' . $settings['compatibleapikey'];
    }

    $curl = new curl();
    $options = [
        'CURLOPT_TIMEOUT' => 45,
        'CURLOPT_FOLLOWLOCATION' => false,
        'CURLOPT_HTTPHEADER' => $headers,
    ];
    $endpoint = quizaccess_proctoring_validate_outbound_endpoint((string)$settings['compatibleendpoint']);
    $options = \quizaccess_proctoring\local\outbound_endpoint_validator::request_options($endpoint) + $options;
    $response = $curl->post($endpoint, json_encode($payload), $options);

    if ($curl->get_errno()) {
        throw new moodle_exception(
            'aireview:compatibleerror',
            'quizaccess_proctoring',
            '',
            'cURL error ' . $curl->get_errno()
        );
    }
    $httpcode = (int)($curl->get_info()['http_code'] ?? 0);
    if ($httpcode >= 400) {
        throw new moodle_exception(
            'aireview:compatibleerror',
            'quizaccess_proctoring',
            '',
            'HTTP ' . $httpcode
        );
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        throw new moodle_exception('aireview:compatibleinvalidjson', 'quizaccess_proctoring');
    }
    if (!empty($decoded['error']['message'])) {
        throw new moodle_exception('aireview:compatibleerror', 'quizaccess_proctoring', '', $decoded['error']['message']);
    }
    if (!empty($decoded['error']) && is_string($decoded['error'])) {
        throw new moodle_exception('aireview:compatibleerror', 'quizaccess_proctoring', '', $decoded['error']);
    }
    // Some OpenAI-compatible servers (for example vLLM) report errors at the top level
    // using an object property set to error together with a message property.
    if (($decoded['object'] ?? '') === 'error' && !empty($decoded['message'])) {
        throw new moodle_exception('aireview:compatibleerror', 'quizaccess_proctoring', '', $decoded['message']);
    }
    $message = $decoded['choices'][0]['message']['content'] ?? '';
    if (is_array($message)) {
        $parts = [];
        foreach ($message as $part) {
            if (isset($part['text']) && is_string($part['text'])) {
                $parts[] = $part['text'];
            }
        }
        $message = implode("\n", $parts);
    }
    if (!is_string($message)) {
        $message = '';
    }

    $result = quizaccess_proctoring_extract_json_object($message);
    if (!is_array($result)) {
        throw new moodle_exception('aireview:compatibleinvalidjson', 'quizaccess_proctoring');
    }

    return $result;
}

/**
 * Build the prompt used for AI image review.
 *
 * @param stdClass $review AI review row.
 * @param int $imagecount Number of images sent.
 * @param array $settings Normalized AI review settings.
 * @return string Prompt.
 */
function quizaccess_proctoring_build_ai_review_prompt(stdClass $review, int $imagecount, array $settings): string {
    global $DB;

    $eventid = (int)($review->eventid ?? 0);
    if ($eventid > 0 || (string)($review->reviewtype ?? '') === 'event') {
        $event = $DB->get_record(
            'quizaccess_proctoring_events',
            ['id' => $eventid],
            'id, eventtype, eventdetail, pagevisibility, currenturl, timemodified'
        );
        $eventtype = $event ? quizaccess_proctoring_get_readable_ai_event_type((string)$event->eventtype) : 'Desktop event';
        $eventdetail = $event ? quizaccess_proctoring_format_ai_event_detail((string)$event->eventdetail) : '';

        if ($event && (string)$event->eventtype === 'phone_detected') {
            return "You are reviewing one webcam frame captured during an online proctored quiz, at the moment "
                . "automatic object detection flagged a possible mobile phone in view. "
                . "Use only visible evidence in the image and the event metadata below. "
                . "Do not identify the student or infer intent from protected traits. "
                . "Mark cheating likely only when a phone or similar device is clearly visible and appears to be "
                . "in active use (held up, looked at, or interacted with) during the quiz. "
                . "Objects that merely resemble a phone (calculator, remote control, glasses case, mug) or a phone "
                . "lying face-down and untouched should be rated suspicious or inconclusive, not cheating likely. "
                . "If no phone-like object is visible at all, say so: the detector may have misfired. "
                . "Return a cautious review score from 0 to 100 where "
                . (int)$settings['decisionthreshold'] . "+ means strong visual evidence that needs escalation. "
                . "This is advisory for a human reviewer, not an automatic misconduct finding.\n\n"
                . "Event type: " . $eventtype . "\n"
                . "Event details: " . $eventdetail . "\n"
                . "Images provided: " . $imagecount;
        }

        if ($event && (string)$event->eventtype === 'face_missing_start') {
            return "You are reviewing one webcam frame captured during an online proctored quiz, at the moment "
                . "the quiz was paused because automatic face detection found no face in view for several seconds. "
                . "Use only visible evidence in the image and the event metadata below. "
                . "Do not identify anyone or infer intent from protected traits. "
                . "An empty seat, a student turned away, poor lighting or a covered camera are expected here and "
                . "on their own are inconclusive, not cheating. "
                . "Mark cheating likely only when the frame clearly shows something else: another person at the "
                . "desk, a phone or notes in use, or the student working on another device. "
                . "If a face is clearly visible, say so, because the detector may have misfired. "
                . "Return a cautious review score from 0 to 100 where "
                . (int)$settings['decisionthreshold'] . "+ means strong visual evidence that needs escalation. "
                . "This is advisory for a human reviewer, not an automatic misconduct finding.\n\n"
                . "Event type: " . $eventtype . "\n"
                . "Event details: " . $eventdetail . "\n"
                . "Images provided: " . $imagecount;
        }

        if ($event && (string)$event->eventtype === 'multiple_faces_detected') {
            return "You are reviewing one webcam frame captured during an online proctored quiz, after automatic "
                . "face detection saw more than one face in view across several consecutive checks. "
                . "Use only visible evidence in the image and the event metadata below. "
                . "Do not identify anyone or infer intent from protected traits. "
                . "Mark cheating likely only when a second person is clearly present and appears to be helping: "
                . "looking at the screen with the student, pointing, talking to them, or passing material. "
                . "A person who is simply in the room, passing behind, or not engaged with the student, should be "
                . "rated suspicious or inconclusive, not cheating likely. "
                . "Faces in photos, posters, screens or reflections are not a second person: if that is all that "
                . "is visible, or only one face is visible, say so, because the detector may have misfired. "
                . "Return a cautious review score from 0 to 100 where "
                . (int)$settings['decisionthreshold'] . "+ means strong visual evidence that needs escalation. "
                . "This is advisory for a human reviewer, not an automatic misconduct finding.\n\n"
                . "Event type: " . $eventtype . "\n"
                . "Event details: " . $eventdetail . "\n"
                . "Images provided: " . $imagecount;
        }

        return "You are reviewing one desktop screenshot captured during an online quiz proctoring event. "
            . "Use only visible evidence in the screenshot and the event metadata below. "
            . "Inspect the entire screenshot, including browser tabs, browser side panels, right-side assistant panels, "
            . "floating browser AI surfaces, and any text outside the Moodle quiz area. "
            . "Do not identify the student or infer intent from protected traits. "
            . "Mark cheating likely when a visible AI/chat/search assistant panel or tab, including Gemini, Ask Gemini, "
            . "Copilot, ChatGPT, Claude, Perplexity, or similar tools, is open during the quiz and appears to show answers, "
            . "explanations, or question-related help. Also mark cheating likely for another person helping; unauthorized notes; "
            . "a phone used for answers; or the quiz being outside the shared screen controls. "
            . "If a browser AI panel is visibly open but its text is unreadable, choose suspicious or inconclusive "
            . "based on visible context. "
            . "If the screenshot only shows a focus-change event without visible unauthorized content, choose inconclusive. "
            . "Return a cautious review score from 0 to 100 where "
            . (int)$settings['decisionthreshold'] . "+ means strong visual evidence that needs escalation. "
            . "This is advisory for a human reviewer, not an automatic misconduct finding.\n\n"
            . "Event type: " . $eventtype . "\n"
            . "Event details: " . $eventdetail . "\n"
            . "Page visibility: " . ($event ? (string)$event->pagevisibility : '') . "\n"
            . "Images provided: " . $imagecount;
    }

    return "You are reviewing proctoring evidence for an online quiz attempt. "
        . "Use only visible evidence in the provided images and the metadata below. "
        . "Do not identify the student or infer intent from protected traits. "
        . "Do not mark cheating likely unless there is clear visual evidence such as another person helping, "
        . "an AI/chat/search answer panel, unauthorized notes, a phone used for answers, or the quiz being outside "
        . "the shared screen controls. If evidence is incomplete, choose inconclusive. "
        . "Return a cautious review score from 0 to 100 where "
        . (int)$settings['decisionthreshold'] . "+ means strong visual evidence that needs escalation. "
        . "This is advisory for a human reviewer, not an automatic misconduct finding.\n\n"
        . "Risk score: " . (int)$review->riskscore . "/100\n"
        . "AI trigger threshold: " . (int)$review->triggerthreshold . "/100\n"
        . "AI decision threshold: " . (int)$settings['decisionthreshold'] . "/100\n"
        . "Images provided: " . $imagecount;
}

/**
 * Extract output text from a Responses API payload.
 *
 * @param array $response Decoded Responses API payload.
 * @return string Output text.
 */
function quizaccess_proctoring_extract_openai_output_text(array $response): string {
    if (!empty($response['output_text']) && is_string($response['output_text'])) {
        return $response['output_text'];
    }
    if (empty($response['output']) || !is_array($response['output'])) {
        return '';
    }

    foreach ($response['output'] as $item) {
        if (empty($item['content']) || !is_array($item['content'])) {
            continue;
        }
        foreach ($item['content'] as $content) {
            if (isset($content['text']) && is_string($content['text'])) {
                return $content['text'];
            }
        }
    }

    return '';
}

/**
 * Execute face recognition task.
 *
 * This function fetches up to 5 tasks from the `quizaccess_proctoring_facematch_task` table, processes each task
 * by performing a face recognition operation, and deletes the processed tasks. The face matching is done using the
 * method specified in the `fcmethod` setting.
 *
 * The function calls the configured Saylor AI API for face matching. After processing, the task is removed from the table.
 *
 * @return bool Returns false if no records are found to process, otherwise performs the task and deletes processed records.
 */
function quizaccess_proctoring_execute_fm_task() {
    global $DB;

    // Fetch up to 5 face match tasks.
    $tasks = $DB->get_records('quizaccess_proctoring_facematch_task', null, '', '*', 0, 5);

    // Get face match method from plugin settings.
    $facematchmethod = quizaccess_proctoring_get_proctoring_settings('fcmethod');

    // If there are no tasks, exit early.
    if (empty($tasks)) {
        mtrace('No face match tasks found.');
        return;
    }

    // Validate face match method.
    if (!quizaccess_proctoring_is_facematch_method_enabled($facematchmethod)) {
        mtrace("Invalid face match method: {$facematchmethod}");
        return;
    }

    // Process each task.
    foreach ($tasks as $row) {
        $rowid = $row->id;
        $reportid = $row->reportid;

        $userfaceimageurl = $row->refimageurl;
        $webcamfaceimageurl = $row->targetimageurl;

        mtrace('Profile Image URL: ' . $userfaceimageurl);
        mtrace('Target Image URL: ' . $webcamfaceimageurl);
        if (!empty($userfaceimageurl) && !empty($webcamfaceimageurl)) {
            // Perform face matching operation.
            quizaccess_proctoring_extracted($userfaceimageurl, $webcamfaceimageurl, $reportid);

            // Execute the query.
            $result = $DB->get_record(
                'quizaccess_proctoring_logs',
                ['id' => $reportid],
                'awsscore, awsflag',
                MUST_EXIST
            );
            mtrace('Face match result: ' . $result->awsscore);

            if ((int)$result->awsflag !== 1) {
                // Delete the task if processed successfully.
                $DB->delete_records('quizaccess_proctoring_facematch_task', ['id' => $rowid]);
                mtrace("Successfully processed and deleted task ID {$rowid} (Report ID: {$reportid}).");
            } else {
                mtrace("Face match failed for report ID {$reportid}.");
            }
        } else {
            mtrace("Missing image URLs for report ID {$reportid}.");
        }
    }
}

/**
 * Execute face recognition logging task.
 *
 * This function fetches distinct records from the `quizaccess_proctoring_logs` table where the `awsflag` is 0, and then processes
 * each record by logging specific quiz details for the corresponding user, course, and quiz ID. After logging the information,
 * a success message is displayed.
 *
 * @return bool Returns false if no records are found to process, otherwise processes the records and logs the data.
 */
function quizaccess_proctoring_log_facematch_task() {
    global $DB;

    // Fetch distinct records where awsflag is 0 using Moodle's get_records_sql.
    $sql = 'SELECT DISTINCT id, courseid, quizid, userid
             FROM {quizaccess_proctoring_logs}
             WHERE awsflag = :awsflag';
    $params = ['awsflag' => 0];
    $records = $DB->get_records_sql($sql, $params);
    // Process each record.
    foreach ($records as $record) {
        $courseid = $record->courseid;
        $quizid = $record->quizid;
        $userid = $record->userid;

        // Log specific quiz details.
        quizaccess_proctoring_log_specific_quiz($courseid, $quizid, $userid);
    }

    // Use Moodle's notification API for success messages.
    mtrace('Log success');
}

/**
 * Log the analysis of a specific quiz for a student.
 *
 * This function fetches the user's profile image and updates the `awsflag` field to mark records as attempted.
 * It then queries the `quizaccess_proctoring_logs` table to retrieve specific records for the quiz and student,
 * checks a random limit for the number of records, and logs the results for each match task.
 *
 * @param int $courseid The ID of the course.
 * @param int $cmid The ID of the course module.
 * @param int $studentid The ID of the student.
 *
 * @return bool Returns `true` if records were processed, `false` if no record was found.
 */
function quizaccess_proctoring_log_specific_quiz($courseid, $cmid, $studentid) {
    global $DB;

    // Get user profile image.
    $profileimageurl = quizaccess_proctoring_get_image_url($studentid);
    if (empty($profileimageurl)) {
        mtrace("No profile image found for user ID {$studentid}.");
        return false;
    }

    // Update all logs to mark as processed.
    $updateparams = [
        'courseid' => $courseid,
        'quizid' => $cmid,
        'userid' => $studentid,
    ];
    $DB->set_field('quizaccess_proctoring_logs', 'awsflag', 1, $updateparams);

    // Get limit from settings or default.
    $defaultlimit = 5;
    $awschecknumber = quizaccess_proctoring_get_proctoring_settings('awschecknumber');

    if ($awschecknumber == '') {
        $limit = $defaultlimit;
    } else if ($awschecknumber > 0) {
        $limit = (int)$awschecknumber;
    } else {
        $limit = $defaultlimit;
    }

    mtrace("Limit for face match task: {$limit}");

    // First get all matching IDs (only IDs for performance).
    $idparams = [
        'courseid' => $courseid,
        'quizid' => $cmid,
        'userid' => $studentid,
    ];
    $idsql = "SELECT id
              FROM {quizaccess_proctoring_logs}
              WHERE courseid = :courseid
              AND quizid = :quizid
              AND userid = :userid
              AND webcampicture != ''";
    $allrecords = $DB->get_fieldset_sql($idsql, $idparams);

    if (empty($allrecords)) {
        mtrace("No snapshots found for user ID {$studentid}");
        return false;
    }

    // Shuffle and slice IDs for randomness.
    shuffle($allrecords);
    $selectedids = array_slice($allrecords, 0, $limit);

    // Avoid proceeding if selected IDs are empty.
    if (empty($selectedids)) {
        mtrace("No selected snapshot IDs to process for user ID {$studentid}");
        return false;
    }

    // Now fetch full data for those selected IDs.
    [$insql, $inparams] = $DB->get_in_or_equal($selectedids, SQL_PARAMS_NAMED);
    $finalsql = "SELECT id, webcampicture
                 FROM {quizaccess_proctoring_logs}
                 WHERE id $insql";
    $records = $DB->get_records_sql($finalsql, $inparams);

    // Insert each snapshot into facematch task table.
    foreach ($records as $record) {
        $facematch = new stdClass();
        $facematch->refimageurl = $profileimageurl;
        $facematch->targetimageurl = $record->webcampicture;
        $facematch->reportid = $record->id;
        $facematch->timemodified = time();

        $DB->insert_record('quizaccess_proctoring_facematch_task', $facematch);
        mtrace("Facematch task created for report ID {$record->id}");
    }

    return true;
}



/**
 * Analyze specific quiz images for face matching.
 *
 * This function fetches the user's profile image, redirects if not available,
 * and processes the quiz records for the student. It fetches the webcam face
 * images for the student, compares them with the profile image, and updates
 * the face match status in the database. The function also handles logging
 * of warnings and updating the `awsflag` status based on the results.
 *
 * @param int $courseid The ID of the course.
 * @param int $cmid The ID of the course module.
 * @param int $studentid The ID of the student.
 * @param mixed $reportpageurl The URL to redirect to in case the reportpage .
 *
 * @return bool Returns `true` if records were processed successfully, `false` if no records found.
 */
function quizaccess_proctoring_analyze_specific_quiz($courseid, $cmid, $studentid, $reportpageurl) {
    global $DB;

    // Get user profile image.
    $profileimageurl = quizaccess_proctoring_get_image_url($studentid);
    $redirecturl = new moodle_url('/mod/quiz/accessrule/proctoring/upload_image.php', ['id' => $studentid]);

    // Redirect if profile image is not available.
    if (!$profileimageurl) {
        redirect(
            $redirecturl,
            get_string('user_image_not_uploaded', 'mod_quiz'),
            1,
            \core\output\notification::NOTIFY_WARNING
        );
    }

    // Update all as attempted.
    $DB->set_field_select(
        'quizaccess_proctoring_logs',
        'awsflag',
        1,
        "courseid = :courseid AND quizid = :quizid AND userid = :userid AND awsflag = :awsflag",
        [
            'courseid' => $courseid,
            'quizid' => $cmid,
            'userid' => $studentid,
            'awsflag' => 0,
        ]
    );

    // Check random limit.
    $limit = 5;
    $awschecknumber = quizaccess_proctoring_get_proctoring_settings('awschecknumber');

    if ($awschecknumber > 0) {
        $limit = (int)$awschecknumber;
    }

    // Prepare SQL query and parameters.
    $basequery = "SELECT e.id as reportid, e.userid as studentid, e.webcampicture as webcampicture,
        e.status as status, e.timemodified as timemodified, u.firstname as firstname,
        u.lastname as lastname, u.email as email
        FROM {quizaccess_proctoring_logs} e
        INNER JOIN {user} u ON u.id = e.userid
        WHERE e.courseid = :courseid AND e.quizid = :quizid AND u.id = :userid AND e.webcampicture != ''";

    $params = [
        'courseid' => $courseid,
        'quizid' => $cmid,
        'userid' => $studentid,
    ];

    if ($limit > 0) {
        $basequery .= " ORDER BY RAND() LIMIT " . (int)$limit; // Ensure $limit is sanitized.
    }
    // Execute the query.
    $sqlexecuted = $DB->get_recordset_sql($basequery, $params);

    // Process each record.
    foreach ($sqlexecuted as $row) {
        $reportid = $row->reportid;
        $userfaceimageurl = $profileimageurl;
        $webcamfaceimageurl = $row->webcampicture;

        if (!$userfaceimageurl || !$webcamfaceimageurl) {
            // Log warning if faces are not found.
            quizaccess_proctoring_log_fm_warning($reportid);

            // Set awsflag = 3 if face not found.
            quizaccess_proctoring_update_match_result($reportid, 0, 3);
            continue;
        }

        // Perform face extraction and comparison.
        quizaccess_proctoring_extracted($userfaceimageurl, $webcamfaceimageurl, $reportid, $reportpageurl);
    }

    // Close the recordset.
    $sqlexecuted->close();

    return true;
}


/**
 * Get proctoring settings values from the database.
 *
 * This function retrieves the value of a specific proctoring setting for the
 * plugin `quizaccess_proctoring` from the Moodle configuration table.
 * If the setting is not found, it returns an empty string.
 *
 * @param string $settingtype The name of the setting to retrieve (e.g., 'awschecknumber').
 *
 * @return string The value of the specified setting, or an empty string if the setting is not found.
 */
function quizaccess_proctoring_get_proctoring_settings($settingtype) {
    global $DB;

    // Query the settings table for the specified setting type.
    $record = $DB->get_record('config_plugins', [
        'plugin' => 'quizaccess_proctoring',
        'name' => $settingtype,
    ], 'value', IGNORE_MISSING);

    // Return the value or an empty string if the setting is not found.
    return $record ? $record->value : '';
}

/**
 * Checks whether a face match method is enabled.
 *
 * @param string|null $method Face match method, or null to read plugin config.
 * @return bool True when the method can perform face matching.
 */
function quizaccess_proctoring_is_facematch_method_enabled(?string $method = null): bool {
    $method = $method ?? quizaccess_proctoring_get_proctoring_settings('fcmethod');
    return $method === 'customapi';
}

/**
 * Checks whether the Saylor AI endpoint is the selected face match method.
 *
 * @param string|null $method Face match method, or null to read plugin config.
 * @return bool True when the Saylor AI endpoint is selected.
 */
function quizaccess_proctoring_is_custom_ai_method(?string $method = null): bool {
    $method = $method ?? quizaccess_proctoring_get_proctoring_settings('fcmethod');
    return $method === 'customapi';
}

/**
 * Checks whether the selected face match method has its required credentials configured.
 *
 * @param string|null $method Face match method, or null to read plugin config.
 * @return bool True when the selected method has enough configuration to call its API.
 */
function quizaccess_proctoring_facematch_credentials_available(?string $method = null): bool {
    $method = $method ?? quizaccess_proctoring_get_proctoring_settings('fcmethod');

    if ($method === 'customapi') {
        return !empty(quizaccess_proctoring_get_proctoring_settings('custom_ai_endpoint')) &&
            !empty(quizaccess_proctoring_get_proctoring_settings('custom_api_key'));
    }

    return false;
}

/**
 * Analyze a specific image for face match and logging.
 *
 * This function performs analysis on a specific image associated with a report.
 * It retrieves face images, performs a face match operation, and updates the database with the results.
 * If the face images are not found, an error is logged, and the user is redirected with an error message.
 *
 * @param int $reportid The ID of the proctoring report record to analyze.
 * @param mixed $redirecturl The URL to redirect to if an error occurs.
 *
 * @return bool Returns true if the analysis was successful, false if no record is found or if an error occurs.
 */
function quizaccess_proctoring_analyze_specific_image($reportid, $redirecturl) {
    global $DB;

    // Fetch the record for the specific report ID.
    $reportdata = $DB->get_record('quizaccess_proctoring_logs', ['id' => $reportid], 'id, courseid, quizid, userid, webcampicture');

    if (!$reportdata) {
        redirect(
            $redirecturl,
            get_string('error_invalid_report', 'quizaccess_proctoring'),
            1,
            \core\output\notification::NOTIFY_ERROR
        );
        return false;
    }

    $studentid = $reportdata->userid;
    $courseid = $reportdata->courseid;
    $cmid = $reportdata->quizid;

    $userfaceimageurl = quizaccess_proctoring_get_image_url($studentid);
    $webcamfaceimageurl = $reportdata->webcampicture;

    if (!$userfaceimageurl || !$webcamfaceimageurl) {
        // Log a face match warning.
        quizaccess_proctoring_log_fm_warning($reportid);

        // Update the match result with an error flag (awsflag = 3).
        quizaccess_proctoring_update_match_result($reportid, 0, 3);

        // Redirect with an error message.
        redirect(
            $redirecturl,
            get_string('error_face_not_found', 'quizaccess_proctoring'),
            1,
            \core\output\notification::NOTIFY_ERROR
        );
        return true;
    }

    // Update logs to mark all as attempted.
    $DB->execute(
        "UPDATE {quizaccess_proctoring_logs}
         SET awsflag = 1
         WHERE courseid = :courseid AND quizid = :quizid AND userid = :userid AND awsflag = 0",
        [
            'courseid' => $courseid,
            'quizid' => $cmid,
            'userid' => $studentid,
        ]
    );

    // Perform face extraction analysis.
    quizaccess_proctoring_extracted($userfaceimageurl, $webcamfaceimageurl, $reportid, $redirecturl);
    redirect(
        $redirecturl,
        get_string('facematch', 'quizaccess_proctoring'),
        1,
        \core\output\notification::NOTIFY_SUCCESS
    );

    return true;
}


/**
 * Analyze a specific image for face match and logging.
 *
 * This function performs analysis on a specific image associated with a report.
 * It retrieves face images, performs a face match operation, and updates the database with the results.
 * If the face images are not found, an error is logged, and the user is redirected with an error message.
 *
 * @param int $reportid The ID of the proctoring report record to analyze.
 *
 * @return bool Returns true if the analysis was successful, false if no record is found or if an error occurs.
 */
function quizaccess_proctoring_analyze_specific_image_from_validate($reportid) {
    global $DB;

    // Fetch report data from the database based on the provided report ID.
    $reportdata = $DB->get_record('quizaccess_proctoring_logs', ['id' => $reportid], 'id, courseid, quizid, userid, webcampicture');

    // If the report data exists, proceed with analysis.
    if ($reportdata) {
        $studentid = $reportdata->userid;
        $courseid = $reportdata->courseid;
        $cmid = $reportdata->quizid;

        $userfaceimageurl = quizaccess_proctoring_get_image_url($studentid);
        $webcamfaceimageurl = $reportdata->webcampicture;

        // If either face image is not found, log the warning and update the result.
        if (!$userfaceimageurl || !$webcamfaceimageurl) {
            // Log the warning for face match.
            quizaccess_proctoring_log_fm_warning($reportid);

            // Update the match result with flag indicating face match failure (awsflag = 3).
            $awsflag = 3;
            quizaccess_proctoring_update_match_result($reportid, 0, $awsflag);
            return;
        }

        // Update all logs as attempted by setting awsflag to 1.
        $DB->execute(
            "UPDATE {quizaccess_proctoring_logs}
             SET awsflag = 1
             WHERE courseid = :courseid AND quizid = :quizid AND userid = :userid AND awsflag = 0",
            [
                'courseid' => $courseid,
                'quizid' => $cmid,
                'userid' => $studentid,
            ]
        );

        if (quizaccess_proctoring_facematch_credentials_available()) {
            quizaccess_proctoring_extracted($userfaceimageurl, $webcamfaceimageurl, $reportid);
        } else {
            quizaccess_proctoring_update_match_result($reportid, 0, 101); // If api is not set.
            return;
        }
    }

    return true;
}


/**
 * Retrieve the face images for a specific report.
 *
 * This function fetches both the user's face image and the webcam face image associated with
 * a given proctoring report. If the user's image is not uploaded, it redirects to the image upload page.
 * If no images are found, the function returns `null` for both face images.
 *
 * @param int $reportid The ID of the proctoring report to fetch the images for.
 *
 * @return array An array containing the user's face image URL and the webcam face image URL.
 *               Both values will be `null` if no images are found.
 */
function quizaccess_proctoring_get_face_images($reportid, bool $redirectmissing = true) {
    global $DB;

    // Fetch report data for the given report ID.
    $reportdata = $DB->get_record('quizaccess_proctoring_logs', ['id' => $reportid]);

    if (!$reportdata) {
        return [null, null];
    }

    $studentid = $reportdata->userid;

    // Fetch webcam face images associated with the report.
    $webcamfaceimage = $DB->get_records(
        'quizaccess_proctoring_face_images',
        [
            'parentid' => $reportid,
            'parent_type' => 'camshot_image',
            'facefound' => 1,
        ]
    );

    $webcamfaceimageurl = '';
    if ($webcamfaceimage) {
        // If there are multiple webcam images, use the first one.
        $firstwebcamimage = reset($webcamfaceimage);
        $webcamfaceimageurl = $firstwebcamimage->faceimage;
    }

    // Fetch user image data.
    $userimagerow = $DB->get_record('quizaccess_proctoring_user_images', ['user_id' => $studentid]);

    $redirecturl = new moodle_url('/mod/quiz/accessrule/proctoring/upload_image.php', ['id' => $studentid]);

    // If user image is not uploaded, redirect to upload page with a warning.
    if (!$userimagerow) {
        if ($redirectmissing) {
            redirect(
                $redirecturl,
                get_string('userimagenotuploaded', 'quizaccess_proctoring'),
                1,
                \core\output\notification::NOTIFY_WARNING
            );
        }

        return [null, $webcamfaceimageurl];
    }

    // Fetch the face image associated with the user's image.
    $userfaceimageurl = '';
    if ($userimagerow) {
        $userfaceimagerow = $DB->get_record(
            'quizaccess_proctoring_face_images',
            ['parentid' => $userimagerow->id, 'parent_type' => 'admin_image']
        );

        if ($userfaceimagerow) {
            $userfaceimageurl = $userfaceimagerow->faceimage;
        }
    }

    return [$userfaceimageurl, $webcamfaceimageurl];
}

/**
 * Compares face images and updates the similarity result in the database.
 *
 * This function compares two face images using a similarity function and evaluates the result
 * against a threshold value specified in the configuration. If the similarity is below the threshold,
 * a warning is logged. The result is then updated in the database.
 *
 * @param string $profileimageurl The URL of the profile image to compare.
 * @param string $targetimage The URL of the target image to compare against.
 * @param int $reportid The ID of the report associated with the image comparison.
 * @param string|null $redirecturl The URL to redirect to if an error occurs (optional).
 *
 * @return void
 */
function quizaccess_proctoring_extracted(
    string $profileimageurl,
    string $targetimage,
    int $reportid,
    ?string $redirecturl = null
): void {
    $method = quizaccess_proctoring_get_proctoring_settings('fcmethod');
    $threshold = (float) quizaccess_proctoring_get_proctoring_settings('threshold');
    $similarity = 0;

    if (!quizaccess_proctoring_facematch_credentials_available($method)) {
        if (!empty($redirecturl)) {
            redirect(
                $redirecturl,
                get_string('invalid_facematch_method', 'quizaccess_proctoring'),
                1,
                \core\output\notification::NOTIFY_ERROR
            );
        }
        quizaccess_proctoring_update_match_result($reportid, 0, 101);
        return;
    }

    $similarityresult = quizaccess_proctoring_check_similarity_customapi($profileimageurl, $targetimage, $redirecturl, $reportid);
    $response = json_decode($similarityresult);

    if (!$similarityresult || !$response) {
        quizaccess_proctoring_log_fm_warning($reportid);
        quizaccess_proctoring_update_match_result($reportid, 0, 101);
        return;
    }

    if (isset($response->detail)) {
        if (!empty($redirecturl)) {
            redirect(
                $redirecturl,
                get_string('invalid_api', 'quizaccess_proctoring'),
                1,
                \core\output\notification::NOTIFY_ERROR
            );
        }
        quizaccess_proctoring_update_match_result($reportid, 0, 101);
        return;
    }

    // The service found no face in the reference image itself. No capture of anyone could
    // match it, so this is recorded as its own outcome rather than as a mismatch, and never
    // logged as a face-mismatch warning against the student.
    if (isset($response->reason) && $response->reason === 'reference_no_face') {
        quizaccess_proctoring_update_match_result($reportid, 0, QUIZACCESS_PROCTORING_AWSFLAG_REFERENCE_UNUSABLE);
        return;
    }

    // The service found the reference's face but none in the webcam image: the student was not in
    // view. That is a "no face" capture, not a different person (CPIT-469).
    if (isset($response->reason) && $response->reason === 'no_face_in_capture') {
        quizaccess_proctoring_update_match_result($reportid, 0, 3);
        return;
    }

    if (isset($response->match)) {
        $score = isset($response->score) ? (float)$response->score :
            (isset($response->similarity) ? (float)$response->similarity : 0);
        if (!empty($response->match)) {
            $similarity = $score > 0 ? $score : 100;
        } else {
            // A service from 1.11.8 on reports the similarity of a non-match too, so Moodle's own
            // threshold decides instead of the service's fixed one (CPIT-469). An older service
            // sends none, which stays a non-match at 0.
            $similarity = $score;
        }
        $matched = $threshold > 0 ? $similarity >= $threshold : !empty($response->match);
        if (!$matched) {
            quizaccess_proctoring_log_fm_warning($reportid);
        }

        quizaccess_proctoring_update_match_result($reportid, $similarity, 2);
        return;
    }

    quizaccess_proctoring_log_fm_warning($reportid);
    quizaccess_proctoring_update_match_result($reportid, 0, 101);
}

/**
 * Returns face match similarity from the Saylor AI endpoint.
 *
 * @param string $referenceimageurl The URL of the saved reference image.
 * @param string $targetimageurl The URL of the current webcam image.
 * @param string|null $redirecturl The URL to redirect to if an error occurs.
 * @param int $reportid The ID of the report associated with the image comparison.
 *
 * @return bool|string The API response as a string, or false on failure.
 */
function quizaccess_proctoring_check_similarity_customapi(
    string $referenceimageurl,
    string $targetimageurl,
    $redirecturl,
    $reportid
) {
    $endpoint = trim(quizaccess_proctoring_get_proctoring_settings('custom_ai_endpoint'));
    $apikey = quizaccess_proctoring_get_proctoring_settings('custom_api_key');

    if (empty($endpoint) || empty($apikey)) {
        mtrace('Error: Missing Saylor AI endpoint URL or API key.');
        return false;
    }

    try {
        $endpoint = quizaccess_proctoring_validate_outbound_endpoint($endpoint);
    } catch (moodle_exception $e) {
        mtrace('Error: Configured Saylor AI endpoint URL is not allowed.');
        quizaccess_proctoring_update_match_result((int)$reportid, 0, 101);
        return false;
    }

    $referenceimage = quizaccess_proctoring_pluginfile_url_to_bytes($referenceimageurl);
    $targetimage = quizaccess_proctoring_pluginfile_url_to_bytes($targetimageurl);

    if ($referenceimage === false || $targetimage === false) {
        mtrace('Error: Unable to load images for the Saylor AI endpoint.');
        return false;
    }

    $payload = json_encode([
        'reference_image' => base64_encode($referenceimage),
        'current_snap' => base64_encode($targetimage),
    ]);

    if ($payload === false) {
        mtrace('Error: Unable to encode Saylor AI request payload.');
        return false;
    }

    $curl = new curl();
    $options = [
        'CURLOPT_TIMEOUT' => 30,
        'CURLOPT_FOLLOWLOCATION' => false,
        'CURLOPT_HTTPHEADER' => [
            'X-API-Key: ' . $apikey,
            'Content-Type: application/json',
        ],
    ];

    $options = \quizaccess_proctoring\local\outbound_endpoint_validator::request_options($endpoint) + $options;
    $response = $curl->post($endpoint, $payload, $options);

    if ($curl->get_errno()) {
        if (!empty($redirecturl)) {
            redirect(
                $redirecturl,
                get_string('invalid_service_api', 'quizaccess_proctoring'),
                1,
                \core\output\notification::NOTIFY_ERROR
            );
        } else {
            quizaccess_proctoring_update_match_result($reportid, 0, 101);
        }

        return false;
    }

    return $response;
}

/**
 * Logs a face matching warning for the given report ID.
 *
 * This function checks if a warning already exists for a particular user, course, and quiz.
 * If no warning exists, it inserts a new record into the `quizaccess_proctoring_fm_warnings` table.
 * If the report cannot be found, it logs an error message.
 *
 * @param int $reportid The report ID for which the warning is being logged.
 *
 * @return void
 */
function quizaccess_proctoring_log_fm_warning(int $reportid): void {
    global $DB;

    // Fetch the report data.
    $report = $DB->get_record('quizaccess_proctoring_logs', ['id' => $reportid]);

    // Check if the report exists.
    if ($report) {
        // Extract necessary data.
        $userid = $report->userid;
        $courseid = $report->courseid;
        $quizid = $report->quizid;

        // Check if a warning already exists for this user, course, and quiz.
        $existingwarning = $DB->get_record('quizaccess_proctoring_fm_warnings', [
            'userid' => $userid,
            'courseid' => $courseid,
            'quizid' => $quizid,
        ]);

        // If no warning exists, insert a new record.
        if (!$existingwarning) {
            // Prepare a new warning object.
            $warning = new stdClass();
            $warning->reportid = $reportid;
            $warning->courseid = $courseid;
            $warning->quizid = $quizid;
            $warning->userid = $userid;

            // Insert the new warning record into the database.
            $DB->insert_record('quizaccess_proctoring_fm_warnings', $warning);
        }
    } else {
        // Log a message if the report cannot be found.
        mtrace('Error: Report ID ' . $reportid . ' not found.');
    }
}

/**
 * Decodes and validates a browser-submitted base64 image payload.
 *
 * @param string $data Data URL or base64 image.
 * @param int $maxbytes Maximum decoded byte size.
 * @return string Decoded image bytes.
 * @throws invalid_parameter_exception If the payload is not a valid image.
 */
function quizaccess_proctoring_decode_base64_image_data(string $data, int $maxbytes = 2097152): string {
    $data = trim($data);
    if ($data === '') {
        throw new invalid_parameter_exception('Image payload is empty.');
    }

    if (preg_match('#^data:image/(png|jpeg|jpg|webp);base64,#i', $data)) {
        $data = preg_replace('#^data:image/[^;]+;base64,#i', '', $data);
    } else if (strpos($data, ',') !== false) {
        [, $data] = explode(',', $data, 2);
    }

    $data = preg_replace('/\s+/', '', $data);
    if ($data === '' || ((int)(strlen($data) * 3 / 4) > $maxbytes)) {
        throw new invalid_parameter_exception('Image payload is too large.');
    }

    $decoded = base64_decode($data, true);
    if ($decoded === false || strlen($decoded) > $maxbytes) {
        throw new invalid_parameter_exception('Image payload is invalid.');
    }

    $info = @getimagesizefromstring($decoded);
    if ($info === false || empty($info['mime']) || strpos($info['mime'], 'image/') !== 0) {
        throw new invalid_parameter_exception('Image payload is not an image.');
    }

    $width = (int)($info[0] ?? 0);
    $height = (int)($info[1] ?? 0);
    if ($width <= 0 || $height <= 0 || ($width * $height) > 12000000) {
        throw new invalid_parameter_exception('Image dimensions are invalid.');
    }

    return $decoded;
}

/**
 * Saves the face image as a file and returns its URL.
 *
 * This function decodes a base64 string, saves the image as a file in Moodle's file system,
 * and returns a URL to access the file.
 *
 * @param string $data The base64 encoded image data.
 * @param int $userid The ID of the user who uploaded the image.
 * @param stdClass $record The file record that contains metadata.
 * @param context $context The context for the file (usually the course or activity context).
 * @param stored_file_system $fs The file storage system instance.
 * @return moodle_url The URL to access the saved face image.
 */
function quizaccess_proctoring_geturl_of_faceimage(string $data, int $userid, stdClass $record, $context, $fs): moodle_url {
    $data = quizaccess_proctoring_decode_base64_image_data($data, 2097152);

    // Generate a unique filename for the image.
    $filename = 'faceimage-' . $userid . '-' . time() . random_int(1, 1000) . '.png';

    // Set the filename and context ID in the file record.
    $record->filename = $filename;
    $record->contextid = $context->id;
    $record->userid = $userid;

    // Ensure the file is created in Moodle's file storage system.
    try {
        $fs->create_file_from_string($record, $data);
    } catch (Exception $e) {
        // Handle any exceptions during file storage creation.
        throw new moodle_exception('filecreationerror', 'error', '', $e->getMessage());
    }

    // Return the URL to access the stored file.
    return moodle_url::make_pluginfile_url(
        $context->id,
        $record->component,
        $record->filearea,
        $record->itemid,
        $record->filepath,
        $record->filename,
        false
    );
}

/**
 * Render the inline proctoring summary on the quiz attempt-review page.
 *
 * Called from the output hook {@see \quizaccess_proctoring\hook_callbacks::after_standard_main_region_html()}
 * (CPIT-475; it used to be the legacy standard_after_main_region_html callback). The hook fires on
 * every page, so this self-scopes to the quiz attempt-review page (pagetype `mod-quiz-review`) and
 * returns an empty string everywhere else.
 *
 * When invoked on the review page it resolves the attempt being reviewed (its owner, quiz, course
 * and module) from the `attempt` URL parameter, verifies the quiz is proctored, and — guarded by the
 * existing review capabilities — renders the reusable, read-only per-attempt fragment (risk score,
 * resolved certificate label, AI review status and plain-language summary) inline so exam and
 * proctoring data appear together (Requirements 14.1, 14.2), with the flagged moments and captures
 * and, for a reviewer who may decide it, Release / Confirm on an active hold (CPIT-475).
 *
 * The whole body is defensive: any failure yields an empty string so the inline panel can never
 * break the core review page.
 *
 * @return string Rendered proctoring fragment HTML, or an empty string when it should not be shown.
 */
function quizaccess_proctoring_attempt_review_panel_html(): string {
    global $PAGE, $DB, $USER;

    // Self-scope: only contribute output on the quiz attempt-review page.
    if (!isset($PAGE) || $PAGE->pagetype !== 'mod-quiz-review') {
        return '';
    }

    // The review page identifies the attempt being reviewed via the `attempt` parameter.
    $attemptid = optional_param('attempt', 0, PARAM_INT);
    if ($attemptid <= 0) {
        return '';
    }

    try {
        // Resolve the attempt being reviewed. The panel is keyed on the attempt owner, not the viewer.
        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid], 'id, quiz, userid', IGNORE_MISSING);
        if (!$attempt || (int)$attempt->userid <= 0) {
            return '';
        }

        // Prefer the page's course module; fall back to resolving it from the quiz instance.
        $cm = (isset($PAGE->cm) && $PAGE->cm && $PAGE->cm->modname === 'quiz'
                && (int)$PAGE->cm->instance === (int)$attempt->quiz)
            ? $PAGE->cm
            : get_coursemodule_from_instance('quiz', (int)$attempt->quiz, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return '';
        }

        // Only surface the panel for quizzes that actually require proctoring.
        if (!$DB->record_exists('quizaccess_proctoring', ['quizid' => (int)$attempt->quiz, 'proctoringrequired' => 1])) {
            return '';
        }

        $context = context_module::instance((int)$cm->id, IGNORE_MISSING);
        if (!$context) {
            return '';
        }

        // Guard visibility with the existing review capabilities (read/summary only).
        if (!has_any_capability(
            ['quizaccess/proctoring:reviewriskholds', 'quizaccess/proctoring:viewreport'],
            $context
        )) {
            // The student reviewing their own attempt gets an optional feedback link instead,
            // when the site has a feedback form (CPIT-489).
            $feedback = trim((string)get_config('quizaccess_proctoring', 'feedbackurl'));
            $feedback = $feedback === '' ? '' : clean_param($feedback, PARAM_URL);
            if ((int)$attempt->userid !== (int)$USER->id || $feedback === '') {
                return '';
            }
            $link = new moodle_url($feedback, ['course' => (int)$cm->course, 'exam' => (int)$cm->id, 'source' => 'afterexam']);
            return html_writer::div(
                html_writer::link($link, get_string('feedback:afterexam', 'quizaccess_proctoring'),
                    ['target' => '_blank', 'rel' => 'noopener']),
                'proctoring-after-exam-feedback alert alert-light mt-3'
            );
        }

        return \quizaccess_proctoring\local\attempt_panel::render(
            (int)$cm->course,
            (int)$cm->id,
            (int)$attempt->userid,
            (int)$attempt->id
        );
    } catch (\Throwable $e) {
        // Never let the inline panel break the core attempt-review page.
        debugging(
            'quizaccess_proctoring inline attempt-review panel failed: ' . $e->getMessage(),
            DEBUG_DEVELOPER
        );
        return '';
    }
}
