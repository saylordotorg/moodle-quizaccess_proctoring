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
 * The raw record of one proctored attempt, for diagnosing a problem a student ran into.
 *
 * @package    quizaccess_proctoring
 * @copyright  2026 Saylor Academy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_proctoring\local;

/**
 * Everything the plugin stored about one attempt, unfiltered and in order.
 *
 * The report is written for a reviewer deciding whether a student cheated: it hides neutral
 * events, keeps only the newest 200, and turns stored detail into sentences. None of that helps
 * someone working out why the page logged "Screen sharing stopped" forty times, so this class
 * reads the same rows without any of it - every event type, the client's capture time beside the
 * server's, the detail exactly as the page sent it - and adds a short list of patterns that
 * usually mean the tool misbehaved rather than the student.
 *
 * The log names the student by Moodle user id only and carries no image, so the export can be
 * attached to a ticket.
 */
final class attempt_debug_log {
    /** @var int Events read for one attempt; a longer attempt is cut and says so. */
    public const MAX_EVENTS = 5000;

    /** @var int Events listed on the report page; the download always has them all. */
    public const PAGE_EVENTS = 300;

    /** @var int Times one tool event must repeat before it is called out. */
    public const REPEAT_THRESHOLD = 5;

    /** @var int Seconds between capture and arrival after which an upload counts as late. */
    public const LATE_UPLOAD_SECONDS = 60;

    /**
     * Events that describe the monitoring tool's own state. Many of one of these in an attempt
     * points at the tool; many focus or mouse events are just how the student worked.
     */
    public const TOOL_EVENTS = [
        'screen_share_stopped',
        'screen_marker_missing',
        'screen_marker_not_found',
        'monitor_detection_unavailable',
        'phone_detection_unavailable',
        'face_missing_start',
        'no_face_detected',
        'warning_shown',
    ];

    /**
     * Build the log for one attempt.
     *
     * The caller has already checked that the viewer may see this report.
     *
     * @param int $courseid Course id.
     * @param int $cmid Quiz course-module id.
     * @param int $userid Student.
     * @param int $attemptid Quiz attempt id, or 0 for a report with no attempt behind it.
     * @param int $reportid Proctoring report id.
     * @return array The log, ready for json_encode().
     */
    public static function for_attempt(int $courseid, int $cmid, int $userid, int $attemptid, int $reportid): array {
        global $CFG, $DB;

        $where = 'courseid = :courseid AND quizid = :cmid AND userid = :userid';
        $params = ['courseid' => $courseid, 'cmid' => $cmid, 'userid' => $userid];
        if ($attemptid > 0) {
            $where .= ' AND attemptid = :attemptid';
            $params['attemptid'] = $attemptid;
        } else {
            $where .= ' AND reportid = :reportid';
            $params['reportid'] = $reportid;
        }
        $total = $DB->count_records_select('quizaccess_proctoring_events', $where, $params);
        $records = $DB->get_records_select(
            'quizaccess_proctoring_events',
            $where,
            $params,
            // Newest first, so an attempt past the limit loses its start, not the end, where the
            // problem being diagnosed usually still shows (Codex review).
            'id DESC',
            'id, eventtype, eventdetail, pagevisibility, currenturl, screenshoturl, timemodified, capturedat, requestid',
            0,
            self::MAX_EVENTS
        );
        $names = self::student_names($userid);

        $events = [];
        $snapshot = null;
        foreach ($records as $record) {
            $detail = json_decode((string)$record->eventdetail, true);
            if (!is_array($detail)) {
                // Kept as it was stored: unparseable detail is itself something to diagnose.
                $detail = (string)$record->eventdetail === '' ? [] : ['raw' => (string)$record->eventdetail];
            }
            $detail = self::without_personal_text((string)$record->eventtype, $detail, $names);
            $server = (int)$record->timemodified;
            $client = (int)$record->capturedat;
            if ($record->eventtype === 'monitoring_started') {
                // Rows arrive newest first; the attempt's snapshot is its earliest.
                $snapshot = $detail;
            }
            $events[] = [
                'id' => (int)$record->id,
                'type' => (string)$record->eventtype,
                'reason' => self::reason($detail),
                'timestamp' => $client > 0 ? $client : $server,
                'time' => self::iso($client > 0 ? $client : $server),
                'servertime' => self::iso($server),
                'clienttime' => $client > 0 ? self::iso($client) : null,
                'uploaddelay' => $client > 0 ? $server - $client : null,
                'visibility' => (string)$record->pagevisibility,
                'url' => (string)$record->currenturl,
                'hasscreenshot' => (string)$record->screenshoturl !== '',
                'requestid' => $record->requestid === null ? null : (string)$record->requestid,
                'detail' => $detail,
            ];
        }
        if ($snapshot === null && $total > count($events)) {
            // The snapshot is the attempt's first event, which is the one a cut log has lost.
            $first = $DB->get_records_select(
                'quizaccess_proctoring_events',
                $where . ' AND eventtype = :snapshottype',
                $params + ['snapshottype' => 'monitoring_started'],
                'id ASC',
                'id, eventdetail',
                0,
                1
            );
            $decoded = $first ? json_decode((string)reset($first)->eventdetail, true) : null;
            $snapshot = is_array($decoded) ? $decoded : null;
        }
        // In the order things happened on the student's machine; arrival order breaks ties.
        usort($events, function (array $a, array $b): int {
            return [$a['timestamp'], $a['id']] <=> [$b['timestamp'], $b['id']];
        });

        $captures = self::webcam_captures($courseid, $cmid, $userid, $attemptid, $reportid);

        $attempt = ['id' => $attemptid, 'state' => '', 'timestart' => null, 'timefinish' => null,
            'startedat' => null, 'finishedat' => null];
        if ($attemptid > 0) {
            $row = $DB->get_record('quiz_attempts', ['id' => $attemptid, 'userid' => $userid], 'id, state, timestart, timefinish');
            if ($row) {
                $attempt['state'] = (string)$row->state;
                $attempt['timestart'] = (int)$row->timestart ?: null;
                $attempt['timefinish'] = (int)$row->timefinish ?: null;
                $attempt['startedat'] = (int)$row->timestart ? self::iso((int)$row->timestart) : null;
                $attempt['finishedat'] = (int)$row->timefinish ? self::iso((int)$row->timefinish) : null;
            }
        }

        $summary = self::summarise($events);

        return [
            'generated' => self::iso(time()),
            'plugin' => [
                'component' => 'quizaccess_proctoring',
                'version' => (string)get_config('quizaccess_proctoring', 'version'),
                'moodle' => (string)($CFG->release ?? ''),
            ],
            'scope' => ['courseid' => $courseid, 'cmid' => $cmid, 'userid' => $userid, 'reportid' => $reportid],
            'attempt' => $attempt,
            // What the attempt was expected to collect and in which browser, as recorded at its start.
            'monitoring' => $snapshot,
            'issues' => self::issues($events, $summary, $captures, $attempt, $snapshot),
            'summary' => $summary,
            'eventcount' => $total,
            'truncated' => $total > count($events),
            'eventlimit' => self::MAX_EVENTS,
            'events' => $events,
            'webcamcaptures' => $captures,
        ];
    }

    /**
     * The names and addresses the student goes by, to keep them out of the log.
     *
     * @param int $userid Student.
     * @return string[] Longest first, so a full name is replaced before its parts.
     */
    private static function student_names(int $userid): array {
        global $DB;

        $user = $DB->get_record(
            'user',
            ['id' => $userid],
            'id, username, email, firstname, lastname, middlename, alternatename, firstnamephonetic, lastnamephonetic'
        );
        if (!$user) {
            return [];
        }
        $names = [];
        $fields = ['username', 'email', 'firstname', 'lastname', 'middlename', 'alternatename',
            'firstnamephonetic', 'lastnamephonetic'];
        foreach ($fields as $field) {
            $value = trim((string)$user->$field);
            // A one or two letter name would blank out half of every sentence.
            if (\core_text::strlen($value) >= 3) {
                $names[] = $value;
            }
        }
        $names = array_unique($names);
        usort($names, function (string $a, string $b): int {
            return \core_text::strlen($b) <=> \core_text::strlen($a);
        });
        return $names;
    }

    /**
     * Event detail with anything that names the student taken out.
     *
     * The log is meant to be attached to a ticket, and promises to identify the student by id
     * only. A notification the student was sent is stored with its finished wording, which the
     * [firstname] and [fullname] placeholders have already personalised, so that wording is left
     * out; and the student's name is removed from any other text, wherever it turns up
     * (Codex review).
     *
     * @param string $type Event type.
     * @param array $detail Decoded event detail.
     * @param string[] $names Output of student_names().
     * @return array
     */
    private static function without_personal_text(string $type, array $detail, array $names): array {
        if ($type === 'notification_sent') {
            foreach (['subject', 'body'] as $field) {
                if (isset($detail[$field]) && is_string($detail[$field])) {
                    $detail[$field] = '[not exported: ' . \core_text::strlen($detail[$field]) . ' characters]';
                }
            }
        }
        if ($names) {
            array_walk_recursive($detail, function (&$value) use ($names): void {
                if (is_string($value) && $value !== '') {
                    $value = str_ireplace($names, '[student]', $value);
                }
            });
        }
        return $detail;
    }

    /**
     * The webcam capture rows of the attempt, without their images.
     *
     * @param int $courseid Course id.
     * @param int $cmid Quiz course-module id.
     * @param int $userid Student.
     * @param int $attemptid Quiz attempt id, or 0.
     * @param int $reportid Proctoring report id.
     * @return array[] One entry per stored row, oldest first.
     */
    private static function webcam_captures(int $courseid, int $cmid, int $userid, int $attemptid, int $reportid): array {
        global $DB;

        $where = 'courseid = :courseid AND quizid = :cmid AND userid = :userid';
        $params = ['courseid' => $courseid, 'cmid' => $cmid, 'userid' => $userid];
        if ($attemptid > 0) {
            // The logs table keeps the attempt id in its status column.
            $where .= ' AND status = :attemptid';
            $params['attemptid'] = $attemptid;
        } else {
            $where .= ' AND id = :reportid';
            $params['reportid'] = $reportid;
        }
        $records = $DB->get_records_select(
            'quizaccess_proctoring_logs',
            $where,
            $params,
            'id ASC',
            'id, webcampicture, awsscore, awsflag, deletionprogress, timemodified, capturedat, requestid',
            0,
            self::MAX_EVENTS
        );
        $captures = [];
        foreach ($records as $record) {
            $server = (int)$record->timemodified;
            $client = (int)$record->capturedat;
            $captures[] = [
                'id' => (int)$record->id,
                'timestamp' => $client > 0 ? $client : $server,
                'time' => self::iso($client > 0 ? $client : $server),
                'servertime' => self::iso($server),
                'uploaddelay' => $client > 0 ? $server - $client : null,
                // A row without an image is the record of an attempt page load, not a capture.
                'hasimage' => trim((string)$record->webcampicture) !== '',
                'facematchflag' => (int)$record->awsflag,
                'facematchscore' => (int)$record->awsscore,
                'deletionprogress' => (int)$record->deletionprogress,
                'requestid' => $record->requestid === null ? null : (string)$record->requestid,
            ];
        }
        return $captures;
    }

    /**
     * Count the events by type and reason, with when each was first and last seen.
     *
     * @param array[] $events Events from for_attempt(), in time order.
     * @return array[] One entry per type and reason, most frequent first.
     */
    private static function summarise(array $events): array {
        $groups = [];
        foreach ($events as $event) {
            $key = $event['type'] . '|' . $event['reason'];
            if (!isset($groups[$key])) {
                $groups[$key] = ['type' => $event['type'], 'reason' => $event['reason'], 'count' => 0,
                    'first' => $event['time'], 'last' => $event['time'], 'mediangap' => null, 'times' => []];
            }
            $groups[$key]['count']++;
            $groups[$key]['last'] = $event['time'];
            $groups[$key]['times'][] = $event['timestamp'];
        }
        foreach ($groups as $key => $group) {
            $gaps = [];
            for ($i = 1; $i < count($group['times']); $i++) {
                $gaps[] = $group['times'][$i] - $group['times'][$i - 1];
            }
            if ($gaps) {
                sort($gaps);
                // A steady gap between repeats is the signature of a timer, not of a person.
                $groups[$key]['mediangap'] = $gaps[intdiv(count($gaps), 2)];
            }
            unset($groups[$key]['times']);
        }
        $groups = array_values($groups);
        usort($groups, function (array $a, array $b): int {
            return [$b['count'], $a['type'], $a['reason']] <=> [$a['count'], $b['type'], $b['reason']];
        });
        return $groups;
    }

    /**
     * Patterns in the log that usually mean the tool, not the student, is the problem.
     *
     * Each is a lead to follow, not a verdict: the message says what was seen and no more.
     *
     * @param array[] $events Events in time order.
     * @param array[] $summary Output of summarise().
     * @param array[] $captures Webcam capture rows.
     * @param array $attempt Attempt state and times.
     * @param array|null $snapshot The attempt's monitoring snapshot, when it has one.
     * @return array[] Each with code, message and data.
     */
    private static function issues(array $events, array $summary, array $captures, array $attempt, ?array $snapshot): array {
        $issues = [];
        $add = function (string $code, $a, array $data) use (&$issues): void {
            $issues[] = [
                'code' => $code,
                'message' => get_string('debuglog:issue_' . $code, 'quizaccess_proctoring', $a),
                'data' => $data,
            ];
        };

        foreach ($summary as $group) {
            if ($group['count'] < self::REPEAT_THRESHOLD || !in_array($group['type'], self::TOOL_EVENTS, true)) {
                continue;
            }
            $label = $group['type'] . ($group['reason'] !== '' ? ' (' . $group['reason'] . ')' : '');
            $add('repeated', (object)[
                'event' => $label,
                'count' => $group['count'],
                'gap' => (int)$group['mediangap'],
            ], $group);
        }

        $late = [];
        $missing = [];
        $afterfinish = 0;
        foreach ($events as $event) {
            if ($event['uploaddelay'] !== null && $event['uploaddelay'] > self::LATE_UPLOAD_SECONDS) {
                $late[] = $event['uploaddelay'];
            }
            if (is_array($event['detail']) && !empty($event['detail']['capturemissing'])) {
                $reason = (string)$event['detail']['capturemissing'];
                $missing[$reason] = ($missing[$reason] ?? 0) + 1;
            }
            // Events the server writes about an attempt afterwards (a reset, a notification) carry
            // no client time, so only what the page itself captured counts here.
            if (
                $attempt['timefinish'] && $event['clienttime'] !== null
                    && $event['timestamp'] > $attempt['timefinish'] + self::LATE_UPLOAD_SECONDS
            ) {
                $afterfinish++;
            }
        }
        if ($late) {
            $add(
                'lateuploads',
                (object)['count' => count($late), 'max' => max($late)],
                ['count' => count($late), 'maxseconds' => max($late)]
            );
        }
        if ($missing) {
            arsort($missing);
            $parts = [];
            foreach ($missing as $reason => $count) {
                $parts[] = $reason . ' ×' . $count;
            }
            $add('capturemissing', (object)['count' => array_sum($missing), 'reasons' => implode(', ', $parts)], $missing);
        }
        if ($afterfinish > 0) {
            $add('afterfinish', $afterfinish, ['count' => $afterfinish]);
        }

        $interval = (int)($snapshot['interval'] ?? 0);
        $images = array_values(array_filter($captures, function (array $capture): bool {
            return $capture['hasimage'];
        }));
        if ($interval > 0 && !empty($snapshot['webcam']) && count($images) > 1) {
            $times = array_column($images, 'timestamp');
            sort($times);
            $longest = 0;
            $longestat = 0;
            for ($i = 1; $i < count($times); $i++) {
                if ($times[$i] - $times[$i - 1] > $longest) {
                    $longest = $times[$i] - $times[$i - 1];
                    $longestat = $times[$i - 1];
                }
            }
            if ($longest > 3 * $interval) {
                $add(
                    'webcamgap',
                    (object)['gap' => $longest, 'interval' => $interval, 'time' => self::iso($longestat)],
                    ['gapseconds' => $longest, 'intervalseconds' => $interval, 'after' => self::iso($longestat)]
                );
            }
        }

        if ($events && $snapshot === null) {
            $add('nosnapshot', null, []);
        }
        return $issues;
    }

    /**
     * The log arranged for the report's Debug log tab.
     *
     * @param array $log Output of for_attempt().
     * @param string $downloadurl Where the JSON export is served.
     * @return array Template context.
     */
    public static function template_context(array $log, string $downloadurl): array {
        $clock = function (?int $timestamp): string {
            return $timestamp ? userdate($timestamp, '%H:%M:%S') : '';
        };
        $bytime = array_column($log['events'], 'timestamp', 'time');

        $summary = [];
        foreach ($log['summary'] as $group) {
            $summary[] = [
                'type' => $group['type'],
                'reason' => $group['reason'],
                'count' => $group['count'],
                'first' => $clock($bytime[$group['first']] ?? null),
                'last' => $clock($bytime[$group['last']] ?? null),
                'gap' => $group['mediangap'] === null ? '' : $group['mediangap'] . 's',
            ];
        }

        // The page lists the end of a long attempt, where a problem usually still shows.
        $shown = array_slice($log['events'], -self::PAGE_EVENTS);
        $rows = [];
        foreach ($shown as $event) {
            $rows[] = [
                'id' => $event['id'],
                'time' => $clock($event['timestamp']),
                'delay' => $event['uploaddelay'] === null ? '' : $event['uploaddelay'] . 's',
                'late' => $event['uploaddelay'] !== null && $event['uploaddelay'] > self::LATE_UPLOAD_SECONDS,
                'type' => $event['type'],
                'visibility' => $event['visibility'],
                'hasscreenshot' => $event['hasscreenshot'],
                'detail' => $event['detail'] ? json_encode($event['detail'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '',
            ];
        }

        $monitoring = $log['monitoring'] ?? [];
        $monitors = [];
        foreach ((array)($monitoring['monitors'] ?? []) as $name => $on) {
            $monitors[] = $name . ': ' . ($on ? 'on' : 'off');
        }
        $facts = [
            ['label' => get_string('debuglog:factattempt', 'quizaccess_proctoring'),
                'value' => $log['attempt']['id'] . ($log['attempt']['state'] !== '' ? ' (' . $log['attempt']['state'] . ')' : '')],
            ['label' => get_string('debuglog:factreport', 'quizaccess_proctoring'), 'value' => $log['scope']['reportid']],
            ['label' => get_string('debuglog:factuser', 'quizaccess_proctoring'), 'value' => $log['scope']['userid']],
            ['label' => get_string('debuglog:factbrowser', 'quizaccess_proctoring'),
                'value' => trim(($monitoring['browser'] ?? '') . ' / ' . ($monitoring['os'] ?? ''), ' /')],
            ['label' => get_string('debuglog:factmonitors', 'quizaccess_proctoring'), 'value' => implode(', ', $monitors)],
            ['label' => get_string('debuglog:factplugin', 'quizaccess_proctoring'), 'value' => $log['plugin']['version']],
        ];
        $facts = array_values(array_filter($facts, function (array $fact): bool {
            return (string)$fact['value'] !== '';
        }));

        return [
            'downloadurl' => $downloadurl,
            'issues' => array_map(function (array $issue): array {
                return ['message' => $issue['message']];
            }, $log['issues']),
            'hasissues' => !empty($log['issues']),
            'facts' => $facts,
            'summary' => $summary,
            'hassummary' => !empty($summary),
            'events' => $rows,
            'hasevents' => !empty($rows),
            'eventsheading' => get_string('debuglog:eventsheading', 'quizaccess_proctoring', (object)[
                'shown' => count($rows),
                'total' => (int)$log['eventcount'],
            ]),
            'partial' => count($rows) < (int)$log['eventcount'],
            // The download itself is cut for a very long attempt, and has to say so.
            'truncated' => !empty($log['truncated']) ? get_string('debuglog:truncated', 'quizaccess_proctoring', (object)[
                'kept' => count($log['events']),
                'total' => (int)$log['eventcount'],
            ]) : '',
            'capturecount' => count(array_filter($log['webcamcaptures'], function (array $capture): bool {
                return $capture['hasimage'];
            })),
        ];
    }

    /**
     * The file name the export downloads as.
     *
     * @param array $log Output of for_attempt().
     * @return string
     */
    public static function filename(array $log): string {
        return clean_filename(sprintf(
            'proctoring-debug-cm%d-user%d-attempt%d-%s.json',
            $log['scope']['cmid'],
            $log['scope']['userid'],
            $log['attempt']['id'],
            gmdate('Ymd-His')
        ));
    }

    /**
     * What an event says caused it, when it says.
     *
     * @param array $detail Decoded event detail.
     * @return string
     */
    private static function reason(array $detail): string {
        foreach (['reason', 'key'] as $field) {
            if (isset($detail[$field]) && is_scalar($detail[$field]) && (string)$detail[$field] !== '') {
                return (string)$detail[$field];
            }
        }
        return '';
    }

    /**
     * A timestamp in UTC, so a log reads the same whoever opens it.
     *
     * @param int $timestamp Unix time.
     * @return string ISO 8601.
     */
    private static function iso(int $timestamp): string {
        return gmdate('Y-m-d\TH:i:s\Z', $timestamp);
    }
}
