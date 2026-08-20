<?php

namespace App\Repository;

use App\Entity\Vorbereitung;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class VorbereitungRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Vorbereitung::class);
    }

    public function findByCentre(int $centreId, array $filtres = []): array
    {
        $qb = $this->createQueryBuilder('v')
            ->leftJoin('v.etudiant', 'e')
            ->leftJoin('v.centre', 'c')
            ->addSelect('e', 'c')
            ->where('v.centre = :centreId')
            ->setParameter('centreId', $centreId)
            ->orderBy('v.createdAt', 'DESC');

        if (!empty($filtres['examen'])) {
            $qb->andWhere('v.examen = :examen')
               ->setParameter('examen', $filtres['examen']);
        }

        if (!empty($filtres['niveauExamen'])) {
            $qb->andWhere('v.niveauExamen = :niveau')
               ->setParameter('niveau', strtoupper($filtres['niveauExamen']));
        }

        if (!empty($filtres['statut'])) {
            $qb->andWhere('v.statut = :statut')
               ->setParameter('statut', $filtres['statut']);
        }

        if (!empty($filtres['typeParticipant'])) {
            $qb->andWhere('v.typeParticipant = :type')
               ->setParameter('type', $filtres['typeParticipant']);
        }

        return $qb->getQuery()->getResult();
    }

    public function findAllForAdmin(array $filtres = []): array
    {
        $qb = $this->createQueryBuilder('v')
            ->leftJoin('v.etudiant', 'e')
            ->leftJoin('v.centre', 'c')
            ->addSelect('e', 'c')
            ->orderBy('v.createdAt', 'DESC');

        if (!empty($filtres['centreId'])) {
            $qb->andWhere('v.centre = :centreId')
               ->setParameter('centreId', $filtres['centreId']);
        }

        if (!empty($filtres['examen'])) {
            $qb->andWhere('v.examen = :examen')
               ->setParameter('examen', $filtres['examen']);
        }

        if (!empty($filtres['niveauExamen'])) {
            $qb->andWhere('v.niveauExamen = :niveau')
               ->setParameter('niveau', strtoupper($filtres['niveauExamen']));
        }

        if (!empty($filtres['statut'])) {
            $qb->andWhere('v.statut = :statut')
               ->setParameter('statut', $filtres['statut']);
        }

        return $qb->getQuery()->getResult();
    }

    public function statsParExamenEtNiveau(int $centreId = null): array
    {
        $qb = $this->createQueryBuilder('v')
            ->select(
                'v.examen',
                'v.niveauExamen',
                'COUNT(v.id) as total',
                'SUM(CASE WHEN v.statut = \'reussi\' THEN 1 ELSE 0 END) as nbReussi',
                'SUM(CASE WHEN v.statut = \'echoue\' THEN 1 ELSE 0 END) as nbEchoue',
                'SUM(CASE WHEN v.statut = \'en_preparation\' THEN 1 ELSE 0 END) as nbEnPreparation',
                'SUM(v.prix) as totalPrix'
            )
            ->groupBy('v.examen', 'v.niveauExamen')
            ->orderBy('v.examen', 'ASC')
            ->addOrderBy('v.niveauExamen', 'ASC');

        if ($centreId) {
            $qb->where('v.centre = :centreId')
               ->setParameter('centreId', $centreId);
        }

        return $qb->getQuery()->getResult();
    }
}