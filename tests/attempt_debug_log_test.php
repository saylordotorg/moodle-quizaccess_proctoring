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
 * Tests for the attempt debug log.
 *
 * @package    quizaccess_proctoring
 * @copyright  2026 Saylor Academy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace quizaccess_proctoring;

use advanced_testcase;
use quizaccess_proctoring\local\attempt_debug_log;

/**
 * Attempt debug log tests.
 *
 * @copyright  2026 Saylor Academy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \quizaccess_proctoring\local\attempt_debug_log
 */
final class attempt_debug_log_test extends advanced_testcase {
    /**
     * Insert an event for user 4's attempt 5.
     *
     * @param string $type Event type.
     * @param array $detail Event detail.
     * @param int $server Server time.
     * @param int $client Client capture time, 0 when the client sent none.
     * @param array $extra Other columns.
     */
    private function event(string $type, array $detail, int $server, int $client = 0, array $extra = []): void {
        global $DB;
        $DB->insert_record('quizaccess_proctoring_events', (object)($extra + [
            'courseid' => 2, 'quizid' => 3, 'userid' => 4, 'attemptid' => 5, 'reportid' => 6,
            'eventtype' => $type, 'eventdetail' => json_encode($detail), 'timemodified' => $server,
            'capturedat' => $client,
        ]));
    }

    /**
     * Insert a webcam capture row for user 4's attempt 5.
     *
     * @param int $time Capture time.
     * @param string $picture Stored image URL.
     */
    private function capture(int $time, string $picture = 'https://example.com/shot.png'): void {
        global $DB;
        $DB->insert_record('quizaccess_proctoring_logs', (object)[
            'courseid' => 2, 'quizid' => 3, 'userid' => 4, 'webcampicture' => $picture, 'status' => 5,
            'timemodified' => $time,
        ]);
    }

    /**
     * Every event of the attempt is there, neutral ones included, in the order it happened.
     */
    public function test_log_holds_every_event_of_the_attempt_in_client_order(): void {
        $this->resetAfterTest();
        $start = 1700000000;
        $this->event('monitoring_started', ['version' => 1, 'webcam' => true, 'screen' => true, 'interval' => 30,
            'browser' => 'Chrome 130', 'os' => 'Windows'], $start);
        // Captured first, arrived second.
        $this->event('focus_lost', ['reason' => 'window_blur'], $start + 40, $start + 20);
        $this->event('warning_shown', ['key' => 'screenshare'], $start + 30, $start + 30, [
            'screenshoturl' => 'https://example.com/a.png', 'pagevisibility' => 'visible',
        ]);
        $this->event('focus_lost', [], $start + 50, 0, ['attemptid' => 99]);

        $log = attempt_debug_log::for_attempt(2, 3, 4, 5, 6);

        $this->assertSame(['monitoring_started', 'focus_lost', 'warning_shown'], array_column($log['events'], 'type'));
        $this->assertSame(3, $log['eventcount']);
        $this->assertFalse($log['truncated']);
        $this->assertSame('Chrome 130', $log['monitoring']['browser']);
        $this->assertSame(20, $log['events'][1]['uploaddelay']);
        $this->assertSame('window_blur', $log['events'][1]['reason']);
        $this->assertNull($log['events'][0]['uploaddelay'], 'no client time, no delay to report');
        $this->assertTrue($log['events'][2]['hasscreenshot']);
        $this->assertSame('2023-11-14T22:13:50Z', $log['events'][2]['time']);
        // Nothing in the export identifies the student beyond the id, and no image is included.
        $json = json_encode($log);
        $this->assertStringNotContainsString('example.com', $json);
    }

    /**
     * A tool event repeating on a timer, late uploads and missing screenshots are called out.
     */
    public function test_tool_patterns_are_reported_as_issues(): void {
        $this->resetAfterTest();
        $start = 1700000000;
        for ($i = 0; $i < 6; $i++) {
            $this->event('screen_share_stopped', ['reason' => 'persistent_monitor_unavailable', 'statusage' => $i,
                'capturemissing' => 'share_stopped'], $start + 15 * $i, $start + 15 * $i);
        }
        // The student's own behaviour, however often, is not a tool problem.
        for ($i = 0; $i < 8; $i++) {
            $this->event('focus_lost', [], $start + $i, $start + $i);
        }
        $this->event('tab_hidden', [], $start + 500, $start + 100);

        $log = attempt_debug_log::for_attempt(2, 3, 4, 5, 6);
        $issues = array_column($log['issues'], null, 'code');

        $this->assertEqualsCanonicalizing(
            ['repeated', 'lateuploads', 'capturemissing', 'nosnapshot'],
            array_keys($issues)
        );
        $this->assertSame(6, $issues['repeated']['data']['count']);
        $this->assertSame(15, $issues['repeated']['data']['mediangap']);
        $this->assertStringContainsString('screen_share_stopped (persistent_monitor_unavailable)', $issues['repeated']['message']);
        $this->assertSame(400, $issues['lateuploads']['data']['maxseconds']);
        $this->assertSame(['share_stopped' => 6], $issues['capturemissing']['data']);
        $this->assertSame('focus_lost', $log['summary'][0]['type'], 'the summary lists the most frequent first');
    }

    /**
     * A long silence between webcam captures is reported against the attempt's own interval.
     */
    public function test_webcam_gap_is_measured_against_the_attempt_interval(): void {
        $this->resetAfterTest();
        $start = 1700000000;
        $this->event('monitoring_started', ['version' => 1, 'webcam' => true, 'screen' => false, 'interval' => 30], $start);
        $this->capture($start);
        $this->capture($start + 30);
        $this->capture($start + 330);
        // The record of a page load: no image, so not a capture.
        $this->capture($start + 100, '');

        $log = attempt_debug_log::for_attempt(2, 3, 4, 5, 6);

        $this->assertCount(4, $log['webcamcaptures']);
        $this->assertSame(['webcamgap'], array_column($log['issues'], 'code'));
        $this->assertSame(300, $log['issues'][0]['data']['gapseconds']);
    }

    /**
     * The export never carries the student's name, even where an event stored it.
     */
    public function test_personal_text_is_kept_out_of_the_log(): void {
        global $DB;
        $this->resetAfterTest();
        $student = $this->getDataGenerator()->create_user(['firstname' => 'Marisol', 'lastname' => 'Okonkwo-Reyes']);
        $start = 1700000000;
        $DB->insert_record('quizaccess_proctoring_events', (object)[
            'courseid' => 2, 'quizid' => 3, 'userid' => $student->id, 'attemptid' => 5, 'reportid' => 0,
            'eventtype' => 'notification_sent', 'timemodified' => $start,
            'eventdetail' => json_encode(['decision' => 'released', 'subject' => 'Hello Marisol',
                'body' => 'Dear Marisol Okonkwo-Reyes, your attempt was released.', 'notificationid' => 7]),
        ]);
        $DB->insert_record('quizaccess_proctoring_events', (object)[
            'courseid' => 2, 'quizid' => 3, 'userid' => $student->id, 'attemptid' => 5, 'reportid' => 0,
            'eventtype' => 'warning_shown', 'timemodified' => $start + 1,
            'eventdetail' => json_encode(['key' => 'screenshare', 'message' => 'MARISOL, share your screen again.']),
        ]);

        $log = attempt_debug_log::for_attempt(2, 3, (int)$student->id, 5, 6);
        $json = json_encode($log);

        $this->assertStringNotContainsStringIgnoringCase('marisol', $json);
        $this->assertStringNotContainsStringIgnoringCase('okonkwo', $json);
        $this->assertStringNotContainsString('your attempt was released', $json);
        $this->assertSame('released', $log['events'][0]['detail']['decision']);
        $this->assertSame(7, $log['events'][0]['detail']['notificationid']);
        $this->assertSame('[student], share your screen again.', $log['events'][1]['detail']['message']);
    }

    /**
     * An attempt past the limit keeps its newest events and its snapshot, and says it was cut.
     */
    public function test_long_attempt_keeps_its_newest_events(): void {
        global $DB;
        $this->resetAfterTest();
        $start = 1700000000;
        $rows = [(object)['courseid' => 2, 'quizid' => 3, 'userid' => 4, 'attemptid' => 5, 'reportid' => 6,
            'eventtype' => 'monitoring_started',
            'eventdetail' => json_encode(['version' => 1, 'webcam' => true, 'screen' => true, 'interval' => 30]),
            'timemodified' => $start]];
        for ($i = 1; $i <= attempt_debug_log::MAX_EVENTS + 2; $i++) {
            $rows[] = (object)['courseid' => 2, 'quizid' => 3, 'userid' => 4, 'attemptid' => 5, 'reportid' => 6,
                'eventtype' => 'focus_lost', 'eventdetail' => '{}', 'timemodified' => $start + $i];
        }
        $DB->insert_records('quizaccess_proctoring_events', $rows);

        $log = attempt_debug_log::for_attempt(2, 3, 4, 5, 6);

        $this->assertTrue($log['truncated']);
        $this->assertSame(attempt_debug_log::MAX_EVENTS + 3, $log['eventcount']);
        $this->assertCount(attempt_debug_log::MAX_EVENTS, $log['events']);
        $last = end($log['events']);
        $this->assertSame($start + attempt_debug_log::MAX_EVENTS + 2, $last['timestamp'], 'the end of the attempt is kept');
        $this->assertSame(30, $log['monitoring']['interval'], 'the snapshot survives the cut');
        $this->assertNotContains('nosnapshot', array_column($log['issues'], 'code'));

        $context = attempt_debug_log::template_context($log, 'https://example.com/dl');
        $this->assertNotSame('', $context['truncated']);
        $newest = end($context['events']);
        $this->assertSame($last['id'], $newest['id'], 'the page lists the newest events of all');
    }

    /**
     * The tab lists the newest events and says when the download has more.
     */
    public function test_template_context_lists_events_and_download(): void {
        $this->resetAfterTest();
        $start = 1700000000;
        $this->event('monitoring_started', ['version' => 1, 'webcam' => true, 'screen' => true, 'interval' => 30,
            'monitors' => ['phone' => true, 'faces' => false], 'browser' => 'Chrome 130', 'os' => 'Windows'], $start);
        $this->event('screen_share_stopped', ['reason' => 'screen_share_ended'], $start + 200, $start + 10);

        $context = attempt_debug_log::template_context(attempt_debug_log::for_attempt(2, 3, 4, 5, 6), 'https://example.com/dl');

        $this->assertSame('https://example.com/dl', $context['downloadurl']);
        $this->assertCount(2, $context['events']);
        $this->assertFalse($context['partial']);
        $this->assertTrue($context['events'][1]['late']);
        $this->assertSame('{"reason":"screen_share_ended"}', $context['events'][1]['detail']);
        $facts = array_column($context['facts'], 'value', 'label');
        $this->assertSame('Chrome 130 / Windows', $facts[get_string('debuglog:factbrowser', 'quizaccess_proctoring')]);
        $this->assertSame('phone: on, faces: off', $facts[get_string('debuglog:factmonitors', 'quizaccess_proctoring')]);
        $this->assertStringStartsWith('proctoring-debug-cm3-user4-attempt5-', attempt_debug_log::filename(
            attempt_debug_log::for_attempt(2, 3, 4, 5, 6)
        ));
    }
}
