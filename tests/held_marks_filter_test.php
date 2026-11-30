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
 * Tests for keeping a held attempt's marks off the student's quiz page.
 *
 * @package    quizaccess_proctoring
 * @copyright  2026 Saylor Academy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace quizaccess_proctoring;

use advanced_testcase;
use mod_quiz\output\attempt_summary_information;
use quizaccess_proctoring\local\held_marks_filter;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/proctoring/lib.php');
require_once($CFG->dirroot . '/mod/quiz/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * The quiz page of a student with an active hold shows the facts of each attempt and no marks
 * (CPIT-541).
 *
 * The filter works on the page Moodle renders, so the summary is rendered here with the quiz's
 * own renderer and template: a Moodle release that changes that markup fails these tests instead
 * of quietly showing the marks again.
 *
 * @covers \quizaccess_proctoring\local\held_marks_filter
 * @copyright  2026 Saylor Academy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class held_marks_filter_test extends advanced_testcase {
    /**
     * An attempt summary as the quiz page prints it for a finished, marked attempt.
     *
     * @return string HTML from the quiz renderer.
     */
    private function rendered_summary(int $attemptnumber = 1): string {
        global $PAGE;

        $summary = new attempt_summary_information();
        $summary->set_caption(get_string('summaryofattemptscaption', 'quiz', $attemptnumber));
        $summary->add_item('state', get_string('attemptstate', 'quiz'), 'Finished');
        $summary->add_item('startedon', get_string('startedon', 'quiz'), 'Thursday, 26 November 2026, 4:40 AM');
        $summary->add_item('completedon', get_string('completedon', 'quiz'), 'Thursday, 26 November 2026, 4:54 AM');
        $summary->add_item('timetaken', get_string('attemptduration', 'quiz'), '14 mins 36 secs');
        // An extra grade item, named by the teacher.
        $summary->add_item('marks7', 'Reading section', '12.00/15.00');
        $summary->add_item('marks', get_string('marks', 'quiz'), '27.00/30.00');
        $summary->add_item('grade', get_string('gradenoun'), '<b>9.00</b> out of 10.00 (<b>90</b>%)');
        $summary->add_item('feedback', get_string('feedback', 'quiz'), 'Excellent work');

        return $PAGE->get_renderer('mod_quiz')->render($summary);
    }

    /**
     * Run the filter with the strings the page would use.
     *
     * @param string $html Page HTML.
     * @param string[]|null $captions Captions of the only summaries to change, or null for all.
     * @return string Filtered HTML.
     */
    private function filter(string $html, ?array $captions = null): string {
        return held_marks_filter::filter(
            $html,
            held_marks_filter::safe_titles(),
            get_string('gradenoun'),
            get_string('riskreview:gradewithheldrow', 'quizaccess_proctoring'),
            $captions
        );
    }

    /**
     * When only some attempts are named, only their summaries lose their marks.
     */
    public function test_only_the_named_attempts_are_filtered(): void {
        $this->resetAfterTest();
        $first = $this->rendered_summary(1);
        $second = $this->rendered_summary(2);
        // Moodle prints the caption this relies on.
        $this->assertStringContainsString(get_string('summaryofattemptscaption', 'quiz', 1), $first);

        $filtered = $this->filter($first . '<hr>' . $second, [get_string('summaryofattemptscaption', 'quiz', 1)]);

        [$filteredfirst, $filteredsecond] = explode('<hr>', $filtered);
        $this->assertStringNotContainsString('27.00/30.00', $filteredfirst);
        $this->assertStringContainsString('14 mins 36 secs', $filteredfirst);
        $this->assertSame($second, $filteredsecond);

        // Attempt 1 is not attempt 10, and naming no attempt changes nothing.
        $tenth = $this->rendered_summary(10);
        $this->assertSame($tenth, $this->filter($tenth, [get_string('summaryofattemptscaption', 'quiz', 1)]));
        $this->assertSame($first, $this->filter($first, []));
    }

    /**
     * Marks, grade, extra grade items and overall feedback go; the facts of the attempt stay.
     */
    public function test_marks_are_removed_from_the_summary_moodle_renders(): void {
        $this->resetAfterTest();
        $html = $this->rendered_summary();
        // The fixture really holds what must not be shown.
        $this->assertStringContainsString('27.00/30.00', $html);
        $this->assertStringContainsString('9.00', $html);

        $filtered = $this->filter('<div id="page">' . $html . '</div><p>after</p>');

        foreach (['27.00/30.00', '9.00', '90', '12.00/15.00', 'Reading section', 'Excellent work'] as $leak) {
            $this->assertStringNotContainsString($leak, $filtered, $leak);
        }
        foreach (['Finished', '4:40 AM', '4:54 AM', '14 mins 36 secs'] as $kept) {
            $this->assertStringContainsString($kept, $filtered, $kept);
        }
        $this->assertStringContainsString(get_string('riskreview:gradewithheldrow', 'quizaccess_proctoring'), $filtered);
        $this->assertSame(1, substr_count($filtered, get_string('riskreview:gradewithheldrow', 'quizaccess_proctoring')));
        // The rest of the page is as it was, and the table is still a table.
        $this->assertStringStartsWith('<div id="page">', $filtered);
        $this->assertStringEndsWith('</div><p>after</p>', $filtered);
        $this->assertSame(substr_count($html, '<table'), substr_count($filtered, '<table'));
        $this->assertSame(substr_count($filtered, '<tr'), substr_count($filtered, '</tr>'));
        $withheld = get_string('riskreview:gradewithheldrow', 'quizaccess_proctoring');
        $this->assertLessThan(strpos($filtered, '</tbody>'), strpos($filtered, $withheld));
    }

    /**
     * Every attempt on the page is covered, each with its own "withheld" row.
     */
    public function test_every_attempt_summary_on_the_page_is_filtered(): void {
        $this->resetAfterTest();
        $html = $this->rendered_summary();

        $filtered = $this->filter($html . '<hr>' . $html);

        $this->assertStringNotContainsString('27.00/30.00', $filtered);
        $this->assertSame(2, substr_count($filtered, get_string('riskreview:gradewithheldrow', 'quizaccess_proctoring')));
    }

    /**
     * A summary with nothing to hide, other tables and pages without a summary are left alone.
     */
    public function test_nothing_else_is_changed(): void {
        global $PAGE;

        $this->resetAfterTest();

        $summary = new attempt_summary_information();
        $summary->add_item('state', get_string('attemptstate', 'quiz'), 'In progress');
        $summary->add_item('startedon', get_string('startedon', 'quiz'), 'Today');
        $inprogress = $PAGE->get_renderer('mod_quiz')->render($summary);
        $this->assertSame($inprogress, $this->filter($inprogress));

        $other = '<table class="generaltable"><tbody><tr><th class="cell" scope="row">Grade</th>'
            . '<td class="cell">9.00</td></tr></tbody></table>';
        $this->assertSame($other, $this->filter($other));

        $this->assertSame('<p>No attempts yet</p>', $this->filter('<p>No attempts yet</p>'));
        $this->assertSame('', $this->filter(''));
    }

    /**
     * Only the quiz page of a student with an active hold is filtered.
     */
    public function test_only_a_student_with_an_active_hold_is_filtered(): void {
        global $DB;

        $this->resetAfterTest();
        set_config('holddecisionnotify', 0, 'quizaccess_proctoring');
        set_config('holdcreatednotify', 0, 'quizaccess_proctoring');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'grade' => 10, 'sumgrades' => 10]);
        $DB->set_field('quiz', 'sumgrades', 10, ['id' => $quiz->id]);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $course->id, false, MUST_EXIST);
        $held = $generator->create_user();
        $other = $generator->create_user();
        $generator->enrol_user($held->id, $course->id, 'student');
        $generator->enrol_user($other->id, $course->id, 'student');

        $now = time();
        $attemptid = (int)$DB->insert_record('quiz_attempts', (object)[
            'quiz' => $quiz->id,
            'userid' => $held->id,
            'attempt' => 1,
            'uniqueid' => 910000,
            'layout' => '1,0',
            'currentpage' => 0,
            'preview' => 0,
            'state' => 'finished',
            'timestart' => $now - 600,
            'timefinish' => $now - 60,
            'timemodified' => $now,
            'timemodifiedoffline' => 0,
            'timecheckstate' => null,
            'sumgrades' => 9,
        ]);

        $this->assertFalse(held_marks_filter::applies((int)$quiz->id, (int)$held->id));

        $holdid = quizaccess_proctoring_apply_risk_hold((int)$course->id, (int)$cm->id, (int)$held->id, $attemptid, 0, 90, 80);
        $this->assertTrue(held_marks_filter::applies((int)$quiz->id, (int)$held->id));
        $this->assertFalse(held_marks_filter::applies((int)$quiz->id, (int)$other->id));
        $this->assertFalse(held_marks_filter::applies(0, (int)$held->id));

        // Another page of the same quiz, and another student's quiz page, are not touched.
        $this->assertFalse(held_marks_filter::start('mod-quiz-review', (int)$quiz->id, (int)$held->id));
        $this->assertFalse(held_marks_filter::start('mod-quiz-view', (int)$quiz->id, (int)$other->id));

        // The held student's quiz page is: what it prints from here on has no marks.
        $summary = $this->rendered_summary();
        ob_start();
        $level = ob_get_level();
        $started = held_marks_filter::start('mod-quiz-view', (int)$quiz->id, (int)$held->id);
        $filtering = ob_get_level() === $level + 1;
        echo $summary;
        if ($filtering) {
            ob_end_flush();
        }
        $output = ob_get_clean();
        $this->assertTrue($started);
        $this->assertTrue($filtering);
        $this->assertStringNotContainsString('27.00/30.00', $output);
        $this->assertStringContainsString('14 mins 36 secs', $output);
        $this->assertStringContainsString(get_string('riskreview:gradewithheldrow', 'quizaccess_proctoring'), $output);

        // Once the hold is released the marks are the student's to see again.
        $this->assertTrue(quizaccess_proctoring_release_risk_hold($holdid, 2));
        $this->assertFalse(held_marks_filter::applies((int)$quiz->id, (int)$held->id));
        $this->assertSame([], held_marks_filter::voided_attempt_numbers((int)$quiz->id, (int)$held->id));
        $this->assertFalse(held_marks_filter::start('mod-quiz-view', (int)$quiz->id, (int)$held->id));

        // A second attempt is held and the violation confirmed: it scores zero, so its marks stay
        // off the page, while the first attempt's are shown.
        $secondid = (int)$DB->insert_record('quiz_attempts', (object)[
            'quiz' => $quiz->id,
            'userid' => $held->id,
            'attempt' => 2,
            'uniqueid' => 910001,
            'layout' => '1,0',
            'currentpage' => 0,
            'preview' => 0,
            'state' => 'finished',
            'timestart' => $now - 500,
            'timefinish' => $now - 30,
            'timemodified' => $now,
            'timemodifiedoffline' => 0,
            'timecheckstate' => null,
            'sumgrades' => 9,
        ]);
        $secondhold = quizaccess_proctoring_apply_risk_hold((int)$course->id, (int)$cm->id, (int)$held->id, $secondid, 0, 90, 80);
        $this->assertTrue(quizaccess_proctoring_confirm_risk_hold($secondhold, 2));
        $this->assertFalse(held_marks_filter::applies((int)$quiz->id, (int)$held->id));
        $this->assertSame([2], held_marks_filter::voided_attempt_numbers((int)$quiz->id, (int)$held->id));
        $this->assertSame([], held_marks_filter::voided_attempt_numbers((int)$quiz->id, (int)$other->id));

        $page = $this->rendered_summary(1) . '<hr>' . $this->rendered_summary(2);
        ob_start();
        $level = ob_get_level();
        $started = held_marks_filter::start('mod-quiz-view', (int)$quiz->id, (int)$held->id);
        $filtering = ob_get_level() === $level + 1;
        echo $page;
        if ($filtering) {
            ob_end_flush();
        }
        [$firstattempt, $secondattempt] = explode('<hr>', ob_get_clean());
        $this->assertTrue($started);
        $this->assertTrue($filtering);
        $this->assertStringContainsString('27.00/30.00', $firstattempt);
        $this->assertStringNotContainsString('27.00/30.00', $secondattempt);
        $this->assertStringContainsString(get_string('riskreview:gradevoidedrow', 'quizaccess_proctoring'), $secondattempt);
    }
}
