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

namespace local_evalfp;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/evalfp/lib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Demonstrates that the grade-to-percentage conversion ignores grademin.
 *
 * @package    local_evalfp
 * @copyright  2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grademin_test extends \advanced_testcase {
    /**
     * A grade item whose scale does not start at 0 must be normalised over its
     * real range: (finalgrade - grademin) / (grademax - grademin) * 100.
     *
     * With grademin = 50, grademax = 100 and finalgrade = 75 the achievement is
     * 50%, not 75%.
     */
    public function test_percentage_respects_grademin(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        // A manual grade item ranging from 50 to 100.
        $gid = (int)$DB->insert_record('grade_items', (object)[
            'courseid' => (int)$course->id,
            'itemtype' => 'manual',
            'itemname' => 'Evidence',
            'gradetype' => \GRADE_TYPE_VALUE,
            'grademax' => 100.0,
            'grademin' => 50.0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // The student scores 75 out of the 50..100 range.
        $DB->insert_record('grade_grades', (object)[
            'itemid' => $gid,
            'userid' => (int)$user->id,
            'finalgrade' => 75.0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $evidences = [
            $gid => (object)['grademax' => 100.0, 'grademin' => 50.0],
        ];
        $users = [(int)$user->id => $user];

        $result = local_evalfp_get_assessment_grade_percentages($users, $evidences);

        $this->assertEqualsWithDelta(50.0, $result[(int)$user->id][$gid], 0.001,
            'A 75 on a 50..100 scale is 50% achievement, not 75%.');
    }

    /**
     * With grademin = 0 the percentage is unchanged (backward compatible).
     */
    public function test_percentage_unchanged_when_grademin_is_zero(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        $gid = (int)$DB->insert_record('grade_items', (object)[
            'courseid' => (int)$course->id,
            'itemtype' => 'manual',
            'itemname' => 'Evidence',
            'gradetype' => \GRADE_TYPE_VALUE,
            'grademax' => 100.0,
            'grademin' => 0.0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $DB->insert_record('grade_grades', (object)[
            'itemid' => $gid,
            'userid' => (int)$user->id,
            'finalgrade' => 75.0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $evidences = [$gid => (object)['grademax' => 100.0, 'grademin' => 0.0]];
        $result = local_evalfp_get_assessment_grade_percentages([(int)$user->id => $user], $evidences);

        $this->assertEqualsWithDelta(75.0, $result[(int)$user->id][$gid], 0.001);
    }

    /**
     * The helper normalises over the real range and rejects unusable ranges.
     */
    public function test_helper_normalises_over_real_range(): void {
        $this->assertEqualsWithDelta(50.0, local_evalfp_grade_to_percentage(75.0, 100.0, 50.0), 0.001);
        $this->assertEqualsWithDelta(75.0, local_evalfp_grade_to_percentage(75.0, 100.0, 0.0), 0.001);
        $this->assertEqualsWithDelta(100.0, local_evalfp_grade_to_percentage(10.0, 10.0, 0.0), 0.001);
        $this->assertNull(local_evalfp_grade_to_percentage(5.0, 10.0, 10.0), 'Zero range must return null.');
    }
}
