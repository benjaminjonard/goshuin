<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\GoshuinchoPhotoRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: GoshuinchoPhotoRepository::class)]
#[ORM\Table(name: 'gos_goshuincho_photo')]
#[ORM\UniqueConstraint(name: 'un_goshuincho_photo_position', columns: ['goshuincho_id', 'position'])]
class GoshuinchoPhoto extends AttachedPhoto
{
    #[ORM\ManyToOne(targetEntity: Goshuincho::class, inversedBy: 'photos')]
    #[ORM\JoinColumn(name: 'goshuincho_id', nullable: false, onDelete: 'CASCADE')]
    private ?Goshuincho $subject = null;

    #[\Override]
    public function getSubject(): ?Goshuincho
    {
        return $this->subject;
    }

    public function setSubject(?Goshuincho $subject): GoshuinchoPhoto
    {
        $this->subject = $subject;

        return $this;
    }
}
