<?php

namespace App\DTOs\CourseSection;

class CourseSectionListDTO
{
    public int $id;
    public string $code;
    public string $name;
    public string $time;
    public string $sectionCode;
    public ?string $room;
    public ?array $session;
    // The curve's settings (see App\Services\Curves\Curve), or null for none
    public ?array $curve;
    // The old field, until the UI reads curve: AVERAGE_BASED with any curve
    public ?string $curveAlgorithm;

    public function __construct(int $id, string $code, string $name, string $time, string $sectionCode, ?string $room, ?array $session = null, ?array $curve = null)
    {
        $this->id           = $id;
        $this->code         = $code;
        $this->name         = $name;
        $this->time         = $time;
        $this->sectionCode = $sectionCode;
        $this->session      = $session;
        $this->room        = $room;
        $this->curve = $curve;
        $this->curveAlgorithm = $curve !== null ? 'AVERAGE_BASED' : null;
    }

    /**
     * Create a DTO from a CourseSection model.
     */
    public static function fromModel($courseSection): self
    {
        // Prepare the session data if the firstSession relation is loaded and exists.
        $sessionData = null;
        if ($courseSection->relationLoaded('firstSession') && $courseSection->firstSession) {
            $sessionData = [
                'id'            => $courseSection->firstSession->id,
                'room'          => $courseSection->firstSession->room,
                'sessionStart' => $courseSection->firstSession->session_start,
                'sessionEnd'   => $courseSection->firstSession->session_end,
            ];
        }
        return new self(
            $courseSection->id,
            $courseSection->course->code,
            $courseSection->course->name,
            $courseSection->time,
            $courseSection->section_code,
            $sessionData["room"] ?? null,
            $sessionData,
            $courseSection->curve
        );
    }
}
