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

namespace quizaccess_proctoring;

use advanced_testcase;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/accessrule/proctoring/lib.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/proctoring/db/upgrade.php');
require_once($CFG->libdir . '/upgradelib.php');

/**
 * The OpenAI model used for image review, and what is asked of it.
 *
 * @package    quizaccess_proctoring
 * @copyright  2026 Saylor Academy
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers ::quizaccess_proctoring_openai_review_payload
 * @covers ::xmldb_quizaccess_proctoring_upgrade
 */
final class ai_review_openai_model_test extends advanced_testcase {

    /**
     * Build a request for a model.
     *
     * @param string $model Model id.
     * @return array Request body.
     */
    private function payload(string $model): array {
        return quizaccess_proctoring_openai_review_payload(
            (object)['eventid' => 0, 'reviewtype' => 'attempt', 'riskscore' => 60, 'triggerthreshold' => 50],
            [['label' => 'Webcam', 'dataurl' => 'data:image/png;base64,AAAA']],
            ['openaimodel' => $model, 'decisionthreshold' => 80]
        );
    }

    /**
     * Models that can reason are told not to; models that reject the option are not sent it.
     */
    public function test_reasoning_is_off_only_where_the_option_exists(): void {
        $this->resetAfterTest();
        foreach (['gpt-5.4-mini', 'gpt-5.6-luna', 'gpt-6-luna'] as $model) {
            $this->assertSame(['effort' => 'none'], $this->payload($model)['reasoning'], $model);
        }
        foreach (['gpt-4.1-mini', 'gpt-4o', 'gpt-5-mini', 'o4-mini'] as $model) {
            $this->assertArrayNotHasKey('reasoning', $this->payload($model), $model);
        }
    }

    /**
     * The images, the schema and the length limit are still sent.
     */
    public function test_the_rest_of_the_request(): void {
        $this->resetAfterTest();
        $payload = $this->payload('gpt-5.4-mini');
        $this->assertSame('gpt-5.4-mini', $payload['model']);
        $this->assertSame(700, $payload['max_output_tokens']);
        $this->assertTrue($payload['text']['format']['strict']);
        $this->assertSame('input_image', $payload['input'][0]['content'][2]['type']);
    }

    /**
     * With nothing configured, the model is one that still exists after 14 January 2027.
     */
    public function test_default_model(): void {
        $this->resetAfterTest();
        set_config('aireviewopenaimodel', '', 'quizaccess_proctoring');
        $this->assertSame('gpt-5.4-mini', quizaccess_proctoring_get_ai_review_settings()['openaimodel']);
    }

    /**
     * The upgrade moves the old default and nothing else.
     */
    public function test_upgrade_moves_only_the_retiring_model(): void {
        $this->resetAfterTest();
        foreach (['gpt-4.1-mini' => 'gpt-5.4-mini', 'gpt-4.1' => 'gpt-4.1', 'gpt-6-luna' => 'gpt-6-luna'] as $before => $after) {
            set_config('aireviewopenaimodel', $before, 'quizaccess_proctoring');
            set_config('version', 2026120100, 'quizaccess_proctoring');
            xmldb_quizaccess_proctoring_upgrade(2026120100);
            $this->assertSame($after, get_config('quizaccess_proctoring', 'aireviewopenaimodel'));
        }
    }
}
