<?php

namespace App\DTOs\CourseSection;

use App\Services\Curves\Curve;

class CourseSectionCreateDTO
{
    public int $semesterId;
    public int $courseId;
    public string $sectionCode;
    public array $courseDays;
    public string $startSessionTime;
    public string $endSessionTime;
    public string $room;
    public ?Curve $curve;

    public function __construct(
        int $semesterId,
        int $courseId,
        string $sectionCode,
        array $courseDays,
        string $startSessionTime,
        string $endSessionTime,
        string $room,
        ?Curve $curve = null
    ) {
        $this->semesterId      = $semesterId;
        $this->courseId        = $courseId;
        $this->sectionCode     = $sectionCode;
        $this->courseDays      = $courseDays;
        $this->startSessionTime = $startSessionTime;
        $this->endSessionTime   = $endSessionTime;
        $this->room             = $room;
        $this->curve            = $curve;
    }
}
