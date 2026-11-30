<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\GoshuinchoPhoto;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends AttachedPhotoRepository<GoshuinchoPhoto>
 */
class GoshuinchoPhotoRepository extends AttachedPhotoRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GoshuinchoPhoto::class);
    }
}
