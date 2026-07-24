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

/**
 * Tests that save paths reject record ids that belong to another course.
 *
 * @package    local_evalfp
 * @copyright  2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class record_ownership_test extends \advanced_testcase {
    /**
     * Inserts a learning outcome and returns its id.
     *
     * @param int $courseid
     * @param string $code
     * @return int
     */
    private function make_ra(int $courseid, string $code): int {
        global $DB;
        $now = time();
        return (int)$DB->insert_record('local_evalfp_course_ra', (object)[
            'courseid' => $courseid,
            'code' => $code,
            'description' => 'RA ' . $code,
            'weight' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Inserts an assessment criterion and returns its id.
     *
     * @param int $courseraid
     * @param string $code
     * @return int
     */
    private function make_ce(int $courseraid, string $code): int {
        global $DB;
        $now = time();
        return (int)$DB->insert_record('local_evalfp_course_ce', (object)[
            'courseraid' => $courseraid,
            'code' => $code,
            'description' => 'CE ' . $code,
            'weight' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Updating a criterion with a courseceid from another course must fail
     * instead of hijacking that criterion.
     */
    public function test_save_ce_rejects_foreign_courseceid(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $coursea = $generator->create_course();
        $courseb = $generator->create_course();

        $raa = $this->make_ra((int)$coursea->id, 'RAA');
        $rab = $this->make_ra((int)$courseb->id, 'RAB');
        $foreignce = $this->make_ce($rab, 'CEB');

        try {
            // Forged hidden courseceid: capability was checked on course A's RA,
            // but the criterion belongs to course B.
            local_evalfp_save_ce($raa, (object)[
                'courseceid' => $foreignce,
                'code' => 'HACK',
                'description' => 'Hijacked',
            ]);
            $this->fail('Expected an exception when updating a criterion of another RA.');
        } catch (\dml_missing_record_exception $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $record = $DB->get_record('local_evalfp_course_ce', ['id' => $foreignce], '*', MUST_EXIST);
        $this->assertSame('CEB', $record->code);
        $this->assertEquals($rab, (int)$record->courseraid);
    }

    /**
     * A criterion that does belong to the RA can still be updated.
     */
    public function test_save_ce_updates_own_criterion(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $ra = $this->make_ra((int)$course->id, 'RA1');
        $ce = $this->make_ce($ra, 'CE1');

        local_evalfp_save_ce($ra, (object)[
            'courseceid' => $ce,
            'code' => 'CE1',
            'description' => 'Updated description',
        ]);

        $this->assertSame('Updated description',
            $DB->get_field('local_evalfp_course_ce', 'description', ['id' => $ce]));
    }

    /**
     * Updating an evaluation with an id from another course must fail.
     */
    public function test_save_evaluation_rejects_foreign_id(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $coursea = $generator->create_course();
        $courseb = $generator->create_course();

        $now = time();
        $foreignid = (int)$DB->insert_record('local_evalfp_course_evaluation', (object)[
            'courseid' => (int)$courseb->id,
            'code' => 'EVB',
            'description' => 'Belongs to course B',
            'type' => LOCAL_EVALFP_EVALUATION_TYPE_PARTIAL,
            'startdate' => usergetmidnight($now),
            'enddate' => usergetmidnight($now) + DAYSECS - 1,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        try {
            local_evalfp_save_evaluation((int)$coursea->id, (object)[
                'id' => $foreignid,
                'code' => 'HACK',
                'description' => 'Hijacked',
                'type' => LOCAL_EVALFP_EVALUATION_TYPE_PARTIAL,
                'startdate' => $now,
                'enddate' => $now,
            ]);
            $this->fail('Expected an exception when updating an evaluation of another course.');
        } catch (\dml_missing_record_exception $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $record = $DB->get_record('local_evalfp_course_evaluation', ['id' => $foreignid], '*', MUST_EXIST);
        $this->assertSame('EVB', $record->code);
        $this->assertEquals((int)$courseb->id, (int)$record->courseid);
    }

    /**
     * Curriculum links must ignore criterion ids that belong to another course.
     */
    public function test_coursemodule_links_ignore_foreign_ce(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $coursea = $generator->create_course();
        $courseb = $generator->create_course();

        $raa = $this->make_ra((int)$coursea->id, 'RAA');
        $owna = $this->make_ce($raa, 'CEA');
        $rab = $this->make_ra((int)$courseb->id, 'RAB');
        $foreignce = $this->make_ce($rab, 'CEB');

        // An activity in course A gives us a real grade item to link against.
        $assign = $generator->create_module('assign', ['course' => $coursea->id]);
        $gradeitem = local_evalfp_get_gradeitem_for_cmid((int)$coursea->id, (int)$assign->cmid);
        $this->assertNotNull($gradeitem);

        // Simulate the submitted checkbox array: one legit id, one forged from course B.
        $_POST['evalfp_ce'] = [$owna, $foreignce];

        local_evalfp_save_coursemodule_curriculum_links((int)$coursea->id, (int)$assign->cmid);

        unset($_POST['evalfp_ce']);

        $linked = $DB->get_fieldset_select(
            'local_evalfp_course_evidence_ce',
            'courseceid',
            'gradeitemid = ?',
            [$gradeitem->id]
        );
        $linked = array_map('intval', $linked);
        $this->assertContains($owna, $linked);
        $this->assertNotContains($foreignce, $linked, 'A forged criterion id from another course must not be linked.');
    }
}
