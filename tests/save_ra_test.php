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
 * Tests for local_evalfp_save_ra().
 *
 * @package    local_evalfp
 * @copyright  2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers ::local_evalfp_save_ra
 */
final class save_ra_test extends \advanced_testcase {
    /**
     * Editing an RA through the ra_edit.php form (which has no weight field)
     * must not reset the weight configured on the ra_weights.php page.
     */
    public function test_editing_ra_preserves_weight(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();

        // Create the RA as ra_edit.php does (form has code + description only).
        $raid = local_evalfp_save_ra((int)$course->id, (object)[
            'courseraid' => 0,
            'code' => 'RA1',
            'description' => 'Original description',
        ]);

        // Assign a weight as the ra_weights.php page does.
        $DB->set_field('local_evalfp_course_ra', 'weight', 60.0, ['id' => $raid]);

        // Edit the RA again through the same path: the submitted data carries
        // no weight property, exactly like a real ra_edit.php submission.
        local_evalfp_save_ra((int)$course->id, (object)[
            'courseraid' => $raid,
            'code' => 'RA1',
            'description' => 'Fixed a typo',
        ]);

        $record = $DB->get_record('local_evalfp_course_ra', ['id' => $raid], '*', MUST_EXIST);
        $this->assertSame('Fixed a typo', $record->description);
        $this->assertEqualsWithDelta(60.0, (float)$record->weight, 0.001,
            'Editing an RA without submitting a weight must preserve the stored weight.');
    }

    /**
     * A weight explicitly provided by the caller is still saved.
     */
    public function test_explicit_weight_is_saved(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();

        $raid = local_evalfp_save_ra((int)$course->id, (object)[
            'courseraid' => 0,
            'code' => 'RA1',
            'description' => 'Desc',
            'weight' => 40.0,
        ]);

        $this->assertEqualsWithDelta(40.0,
            (float)$DB->get_field('local_evalfp_course_ra', 'weight', ['id' => $raid]), 0.001);
    }

    /**
     * Updating with a courseraid that belongs to another course must fail
     * instead of hijacking that course's learning outcome.
     */
    public function test_save_ra_rejects_foreign_courseraid(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $coursea = $generator->create_course();
        $courseb = $generator->create_course();

        $foreignraid = local_evalfp_save_ra((int)$courseb->id, (object)[
            'courseraid' => 0,
            'code' => 'RAB1',
            'description' => 'Belongs to course B',
        ]);

        try {
            // Forged hidden courseraid: capability checked in course A,
            // record belongs to course B.
            local_evalfp_save_ra((int)$coursea->id, (object)[
                'courseraid' => $foreignraid,
                'code' => 'HACKED',
                'description' => 'Hijacked from course A',
            ]);
            $this->fail('Expected an exception when updating an RA of another course.');
        } catch (\dml_missing_record_exception $e) {
            // Expected: the record lookup scoped to course A must fail.
            $this->assertNotEmpty($e->getMessage());
        }

        // The foreign RA must be untouched and still belong to course B.
        $record = $DB->get_record('local_evalfp_course_ra', ['id' => $foreignraid], '*', MUST_EXIST);
        $this->assertSame('RAB1', $record->code);
        $this->assertEquals((int)$courseb->id, (int)$record->courseid);
    }
}
