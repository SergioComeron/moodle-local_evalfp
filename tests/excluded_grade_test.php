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
 * Tests that grades excluded from aggregation are not counted.
 *
 * @package    local_evalfp
 * @copyright  2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class excluded_grade_test extends \advanced_testcase {
    /**
     * Inserts a manual grade item and returns its id.
     *
     * @param int $courseid
     * @return int
     */
    private function make_item(int $courseid): int {
        global $DB;
        return (int)$DB->insert_record('grade_items', (object)[
            'courseid' => $courseid,
            'itemtype' => 'manual',
            'itemname' => 'Evidence',
            'gradetype' => \GRADE_TYPE_VALUE,
            'grademax' => 100.0,
            'grademin' => 0.0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * A grade explicitly excluded from aggregation must not be counted.
     */
    public function test_excluded_grade_is_ignored(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $gid = $this->make_item((int)$course->id);

        // excluded stores the timestamp when the grade was excluded (non-zero = excluded).
        $DB->insert_record('grade_grades', (object)[
            'itemid' => $gid,
            'userid' => (int)$user->id,
            'finalgrade' => 80.0,
            'excluded' => time(),
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $evidences = [$gid => (object)['grademax' => 100.0, 'grademin' => 0.0]];
        $result = local_evalfp_get_assessment_grade_percentages([(int)$user->id => $user], $evidences);

        $this->assertArrayNotHasKey($gid, $result[(int)$user->id] ?? [],
            'A grade excluded from aggregation must not contribute to the averages.');
    }

    /**
     * A normal (non-excluded) grade is still counted.
     */
    public function test_non_excluded_grade_is_counted(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $gid = $this->make_item((int)$course->id);

        $DB->insert_record('grade_grades', (object)[
            'itemid' => $gid,
            'userid' => (int)$user->id,
            'finalgrade' => 80.0,
            'excluded' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $evidences = [$gid => (object)['grademax' => 100.0, 'grademin' => 0.0]];
        $result = local_evalfp_get_assessment_grade_percentages([(int)$user->id => $user], $evidences);

        $this->assertEqualsWithDelta(80.0, $result[(int)$user->id][$gid], 0.001);
    }
}
