<?php

namespace App\DTOs\CourseSection;

use App\Services\Curves\Curve;

class CourseSectionEditDTO
{
    public int $id;
    // Null when the request left it out, which keeps the section code
    public ?string $sectionCode;
    public ?string $curveAlgorithm;
    // Whether the request sent curveAlgorithm, the old field; sent as null, it removes the curve
    public bool $curveAlgorithmSent;
    public ?Curve $curve;
    // Whether the request sent curve; sent as null, it removes the curve
    public bool $curveSent;

    public function __construct(int $id, ?string $sectionCode, ?string $curveAlgorithm, bool $curveAlgorithmSent, ?Curve $curve = null, bool $curveSent = false)
    {
        $this->id = $id;
        $this->sectionCode = $sectionCode;
        $this->curveAlgorithm = $curveAlgorithm;
        $this->curveAlgorithmSent = $curveAlgorithmSent;
        $this->curve = $curve;
        $this->curveSent = $curveSent;
    }
}
