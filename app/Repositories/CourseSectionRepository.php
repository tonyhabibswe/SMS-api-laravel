<?php

namespace App\Repositories;

use App\DTOs\CourseSection\CourseSectionEditDTO;
use App\Models\CourseSection;
use App\Services\Curves\ClassAverageCurve;
use Illuminate\Support\Collection;

class CourseSectionRepository
{
    public function findCourseBySectionId(int $id)
    {
        return CourseSection::with('course')->find($id);
    }
    /**
     * Retrieve all course sections by semester ID with necessary relationships.
     *
     * @param int $semesterId
     * @return Collection
     */
    public function getBySemesterId(int $semesterId): Collection
    {
        return CourseSection::where('semester_id', $semesterId)
            ->with([
                'firstSession',           // Assuming a relationship that retrieves the first session
                'course:id,code,name'     // Eager load only the needed columns from the courses table
            ])
            ->get();
    }

    /**
     * Create a new CourseSection record.
     *
     * @param array $attributes
     * @return CourseSection
     */
    public function createCourseSection(array $attributes)
    {
        return CourseSection::create($attributes);
    }

    /**
     * Attach generated sessions to a given CourseSection.
     *
     * @param CourseSection $courseSection
     * @param array $sessions  Array of CourseSession instances.
     * @return void
     */
    public function attachSessions($courseSection, array $sessions): void
    {
        $courseSection->sessions()->saveMany($sessions);
    }

    /**
     * Update the course section based on the provided DTO.
     *
     * @param CourseSectionEditDTO $dto
     * @return CourseSection|null
     */
    public function updateCourseSection(CourseSectionEditDTO $dto): ?CourseSection
    {
        $courseSection = CourseSection::find($dto->id);
        if (!$courseSection) {
            return null;
        }

        // Not sent keeps the section code
        if ($dto->sectionCode !== null) {
            $courseSection->section_code = $dto->sectionCode;
        }

        // Not sent keeps the curve; sent as null removes it
        if ($dto->curveSent) {
            $courseSection->curve = $dto->curve?->toArray();
        } elseif ($dto->curveAlgorithmSent) {
            // The old field: AVERAGE_BASED keeps the section's curve, or gives
            // one without a curve the class-average curve it stood for
            if ($dto->curveAlgorithm === null) {
                $courseSection->curve = null;
            } elseif ($courseSection->curve === null) {
                $courseSection->curve = ClassAverageCurve::averageBased()->toArray();
            }
        }
        
        $courseSection->save();

        return $courseSection;
    }

    /**
     * Delete the course section with the given ID.
     *
     * @param int $id
     * @return bool True if deletion was successful; false if not found.
     */
    public function deleteCourseSection(int $id): bool
    {
        $courseSection = CourseSection::find($id);
        if (!$courseSection) {
            return false;
        }
        $courseSection->delete();
        return true;
    }

    /**
     * Get course section with relations for grades table.
     */
    public function getCourseSectionWithRelations(int $courseSectionId): ?CourseSection
    {
        return CourseSection::with([
            'course',
            'semester',
            'courseEnrollments.student',
            'courseEnrollments.major'
        ])->find($courseSectionId);
    }
}
