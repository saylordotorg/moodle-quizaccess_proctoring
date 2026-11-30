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
 * Hook callbacks for quizaccess_proctoring.
 *
 * @package    quizaccess_proctoring
 * @copyright  2026 Saylor Academy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$callbacks = [
    [
        // The proctoring panel on the quiz attempt-review page (CPIT-475).
        'hook' => \core\hook\output\after_standard_main_region_html_generation::class,
        'callback' => [\quizaccess_proctoring\hook_callbacks::class, 'after_standard_main_region_html'],
    ],
    [
        // "Proctoring reviews" in the top navigation for cross-course reviewers (CPIT-492).
        'hook' => \core\hook\navigation\primary_extend::class,
        'callback' => [\quizaccess_proctoring\hook_callbacks::class, 'extend_primary_navigation'],
    ],
    [
        // A held attempt's marks stay off the student's quiz page (CPIT-541).
        'hook' => \core\hook\output\before_http_headers::class,
        'callback' => [\quizaccess_proctoring\hook_callbacks::class, 'before_http_headers'],
    ],
];
