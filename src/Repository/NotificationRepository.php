<?php

namespace App\Repository;

use App\Entity\Notification;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    public function findByDestinataire(User $user, array $filtres = []): array
    {
        $qb = $this->createQueryBuilder('n')
            ->leftJoin('n.etudiant', 'e')
            ->leftJoin('n.salle', 's')
            ->leftJoin('n.centre', 'c')
            ->addSelect('e', 's', 'c')
            ->where('n.destinataire = :user')
            ->setParameter('user', $user)
            ->orderBy('n.createdAt', 'DESC');

        if (!empty($filtres['type'])) {
            $qb->andWhere('n.type = :type')
               ->setParameter('type', $filtres['type']);
        }

        if (isset($filtres['estLue'])) {
            $qb->andWhere('n.estLue = :estLue')
               ->setParameter('estLue', $filtres['estLue']);
        }

        if (isset($filtres['estTraitee'])) {
            $qb->andWhere('n.estTraitee = :estTraitee')
               ->setParameter('estTraitee', $filtres['estTraitee']);
        }

        if (!empty($filtres['limit'])) {
            $qb->setMaxResults($filtres['limit']);
        }

        return $qb->getQuery()->getResult();
    }

    public function countNonLues(User $user): int
    {
        return (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->where('n.destinataire = :user')
            ->andWhere('n.estLue = false')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function marquerToutesLues(User $user): void
    {
        $this->createQueryBuilder('n')
            ->update()
            ->set('n.estLue', true)
            ->where('n.destinataire = :user')
            ->andWhere('n.estLue = false')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }
}