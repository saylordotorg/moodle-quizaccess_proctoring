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
 * Keeps a held attempt's marks off the student's quiz page.
 *
 * @package    quizaccess_proctoring
 * @copyright  2026 Saylor Academy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_proctoring\local;

/**
 * Removes the marks from the "Your attempts" list on the quiz page while a hold is active.
 *
 * A hold empties the gradebook grade and the quiz's own grade ({@see risk_hold_enforcer}), but
 * each attempt keeps its marks, and the quiz page prints them in the attempt's summary: a
 * student told "grade withheld" could read "9.00 out of 10.00" just below it (CPIT-541).
 *
 * The quiz gives a plugin no way to change what that summary shows, and the marks themselves
 * must stay on the attempt for staff reports and for the grade a release restores. So the page is
 * changed on its way out: for a student with an active hold on the quiz, every summary row other
 * than the plain facts of the attempt (state, times, duration) is dropped, and one row says the
 * grade is withheld. Dropping what is not known to be safe, rather than what is known to be a
 * mark, means a row Moodle adds later is hidden until someone decides it may be shown.
 *
 * This covers the quiz page only. The attempt review page and the mobile app read the marks
 * their own way; exams that withhold grades do not allow review.
 */
final class held_marks_filter {
    /**
     * Whether the student has an active hold on the quiz.
     *
     * @param int $quizid Quiz instance id (quiz.id).
     * @param int $userid Student id.
     * @return bool
     */
    public static function applies(int $quizid, int $userid): bool {
        global $CFG, $DB;

        if ($quizid <= 0 || $userid <= 0) {
            return false;
        }
        require_once($CFG->dirroot . '/mod/quiz/accessrule/proctoring/lib.php');

        return $DB->record_exists('quizaccess_proctoring_risk_holds', [
            'quizinstance' => $quizid,
            'userid' => $userid,
            'status' => QUIZACCESS_PROCTORING_RISK_HOLD_ACTIVE,
        ]);
    }

    /**
     * Titles of the attempt summary rows that say nothing about the result.
     *
     * @return string[]
     */
    public static function safe_titles(): array {
        return [
            get_string('attemptstate', 'quiz'),
            get_string('startedon', 'quiz'),
            get_string('completedon', 'quiz'),
            get_string('attemptduration', 'quiz'),
            get_string('overdue', 'quiz'),
        ];
    }

    /**
     * Start changing the page being sent, when it is the quiz page of a student with an active hold.
     *
     * Everything the filter needs is worked out now: it runs as the page is flushed, when the
     * database and the string manager may already be closed.
     *
     * @param string $pagetype The page type, e.g. mod-quiz-view.
     * @param int $quizid Quiz instance id of the page's activity, or 0.
     * @param int $userid The user the page is for.
     * @return bool True when the page will be filtered.
     */
    public static function start(string $pagetype, int $quizid, int $userid): bool {
        if ($pagetype !== 'mod-quiz-view' || !self::applies($quizid, $userid)) {
            return false;
        }

        $safetitles = self::safe_titles();
        $title = get_string('gradenoun');
        $text = get_string('riskreview:gradewithheldrow', 'quizaccess_proctoring');
        ob_start(static function (string $html) use ($safetitles, $title, $text): string {
            return self::filter($html, $safetitles, $title, $text);
        });
        return true;
    }

    /**
     * Drop every attempt summary row that is not known to be safe, and say the grade is withheld.
     *
     * Only the quiz's attempt summary tables are touched. A page without one, or with markup this
     * does not recognise, comes back unchanged.
     *
     * @param string $html The page.
     * @param string[] $safetitles Row titles to keep, as plain text.
     * @param string $withheldtitle Title of the row that replaces the dropped ones.
     * @param string $withheldtext Its text.
     * @return string The page without the marks.
     */
    public static function filter(string $html, array $safetitles, string $withheldtitle, string $withheldtext): string {
        if (strpos($html, 'quizreviewsummary') === false) {
            return $html;
        }

        $safe = array_map([self::class, 'normalise'], $safetitles);
        $row = '<tr><th class="cell" scope="row">' . s($withheldtitle) . '</th><td class="cell">' . s($withheldtext) . '</td></tr>';

        $result = preg_replace_callback(
            '~(<table\b[^>]*\bquizreviewsummary\b[^>]*>)(.*?)(</table>)~s',
            static function (array $table) use ($safe, $row): string {
                $dropped = false;
                $body = preg_replace_callback(
                    '~<tr\b[^>]*>\s*<th\b[^>]*>(.*?)</th>\s*<td\b[^>]*>.*?</td>\s*</tr>~s',
                    static function (array $cells) use ($safe, &$dropped): string {
                        if (in_array(self::normalise($cells[1]), $safe, true)) {
                            return $cells[0];
                        }
                        $dropped = true;
                        return '';
                    },
                    $table[2]
                );
                if ($body === null) {
                    return $table[0];
                }
                if ($dropped) {
                    // The new row goes where the rows end, inside the body when there is one.
                    $end = strripos($body, '</tbody>');
                    $body = $end === false ? $body . $row : substr($body, 0, $end) . $row . substr($body, $end);
                }
                return $table[1] . $body . $table[3];
            },
            $html
        );

        return $result === null ? $html : $result;
    }

    /**
     * A row title as comparable plain text.
     *
     * @param string $title Title, possibly with markup.
     * @return string
     */
    private static function normalise(string $title): string {
        $text = html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('~\s+~u', ' ', $text));
    }
}
