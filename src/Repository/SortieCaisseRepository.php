<?php

namespace App\Repository;

use App\Entity\SortieCaisse;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class SortieCaisseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SortieCaisse::class);
    }

    public function totalParCentre(int $centreId, ?string $dateDebut = null, ?string $dateFin = null): float
    {
        $qb = $this->createQueryBuilder('s')
            ->select('SUM(s.montant)')
            ->where('s.centre = :centreId')
            ->setParameter('centreId', $centreId);

        if ($dateDebut) {
            $qb->andWhere('s.dateSortie >= :dateDebut')
               ->setParameter('dateDebut', new \DateTime($dateDebut));
        }

        if ($dateFin) {
            $qb->andWhere('s.dateSortie <= :dateFin')
               ->setParameter('dateFin', new \DateTime($dateFin));
        }

        return (float) $qb->getQuery()->getSingleScalarResult();
    }
}