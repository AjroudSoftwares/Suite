<?php

declare(strict_types=1);

namespace App\Entity;

// The four places of the built-in workflow. A plain string column works too.
enum GuideStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Published = 'published';
}
