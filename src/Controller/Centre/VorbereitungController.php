<?php

namespace App\Controller\Centre;

use App\Entity\Vorbereitung;
use App\Repository\EtudiantRepository;
use App\Repository\VorbereitungRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/centre/vorbereitung')]
class VorbereitungController extends AbstractController
{
    public function __construct(
        private ApiResponseService    $api,
        private VorbereitungRepository $vorbereitungRepo,
        private EtudiantRepository    $etudiantRepo,
        private EntityManagerInterface $em,
    ) {}

    // ── GET /api/centre/vorbereitung ──────────────────────────
    #[Route('', name: 'centre_vorbereitung_list', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if (!$centre) {
            return $this->api->forbidden('Aucun centre associé à votre compte');
        }

        $filtres = [
            'examen'          => $request->query->get('examen'),
            'niveauExamen'    => $request->query->get('niveauExamen'),
            'statut'          => $request->query->get('statut'),
            'typeParticipant' => $request->query->get('typeParticipant'),
        ];

        $liste = $this->vorbereitungRepo->findByCentre($centre->getId(), array_filter($filtres));
        $stats = $this->vorbereitungRepo->statsParExamenEtNiveau($centre->getId());

        return $this->api->success([
            'participants' => array_map(fn($v) => $this->formatVorbereitung($v), $liste),
            'total'        => count($liste),
            'stats'        => $stats,
        ]);
    }

    // ── GET /api/centre/vorbereitung/etudiants-eligibles ──────
    // Liste des étudiants internes éligibles (B1, B2, C1)
    #[Route('/etudiants-eligibles', name: 'centre_vorbereitung_eligibles', methods: ['GET'])]
    public function etudiantsEligibles(): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if (!$centre) {
            return $this->api->forbidden('Aucun centre associé à votre compte');
        }

        $etudiants = $this->etudiantRepo->createQueryBuilder('e')
            ->leftJoin('e.niveau', 'n')
            ->addSelect('n')
            ->where('e.centre = :centre')
            ->andWhere('n.code IN (:niveaux)')
            ->andWhere('e.statut = :statut')
            ->setParameter('centre', $centre)
            ->setParameter('niveaux', Vorbereitung::NIVEAUX_ELIGIBLES)
            ->setParameter('statut', 'actif')
            ->orderBy('n.code', 'ASC')
            ->addOrderBy('e.nom', 'ASC')
            ->getQuery()
            ->getResult();

        $data = array_map(fn($e) => [
            'id'           => $e->getId(),
            'nom'          => $e->getNom(),
            'telephone'    => $e->getTelephone(),
            'niveau'       => [
                'id'      => $e->getNiveau()->getId(),
                'code'    => $e->getNiveau()->getCode(),
                'libelle' => $e->getNiveau()->getLibelle(),
            ],
            'estVorbereitung' => $e->isEstVorbereitung(),
        ], $etudiants);

        return $this->api->success($data);
    }

    // ── POST /api/centre/vorbereitung ─────────────────────────
    #[Route('', name: 'centre_vorbereitung_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        if (!$centre) {
            return $this->api->forbidden('Aucun centre associé à votre compte');
        }

        $data = json_decode($request->getContent(), true);

        // ── Validation commune ────────────────────────────────
        if (empty($data['typeParticipant'])) {
            return $this->api->error('Le typeParticipant est obligatoire : interne ou externe');
        }

        if (!in_array($data['typeParticipant'], ['interne', 'externe'])) {
            return $this->api->error('typeParticipant invalide : interne ou externe');
        }

        if (empty($data['examen'])) {
            return $this->api->error('L\'examen est obligatoire : goethe, ecl, telc, osd');
        }

        if (!in_array($data['examen'], Vorbereitung::examensValides())) {
            return $this->api->error(
                'Examen invalide. Valeurs : ' . implode(', ', Vorbereitung::examensValides())
            );
        }

        if (empty($data['niveauExamen'])) {
            return $this->api->error('Le niveauExamen est obligatoire : B1, B2 ou C1');
        }

        if (!in_array(strtoupper($data['niveauExamen']), Vorbereitung::NIVEAUX_ELIGIBLES)) {
            return $this->api->error('Niveau invalide. Valeurs : B1, B2, C1');
        }

        if (empty($data['prix']) || (float)$data['prix'] <= 0) {
            return $this->api->error('Le prix est obligatoire et doit être supérieur à 0');
        }

        $vorbereitung = new Vorbereitung();
        $vorbereitung->setCentre($centre);
        $vorbereitung->setEnregistrePar($user);
        $vorbereitung->setTypeParticipant($data['typeParticipant']);
        $vorbereitung->setExamen($data['examen']);
        $vorbereitung->setNiveauExamen($data['niveauExamen']);
        $vorbereitung->setPrix((string)(float)$data['prix']);
        $vorbereitung->setNotes($data['notes'] ?? null);

        if (!empty($data['dateExamen'])) {
            $vorbereitung->setDateExamen(new \DateTime($data['dateExamen']));
        }

        // ── Participant interne ───────────────────────────────
        if ($data['typeParticipant'] === 'interne') {
            if (empty($data['etudiantId'])) {
                return $this->api->error('L\'etudiantId est obligatoire pour un participant interne');
            }

            $etudiant = $this->etudiantRepo->find($data['etudiantId']);

            if (!$etudiant) {
                return $this->api->notFound('Étudiant introuvable');
            }

            if ($etudiant->getCentre()->getId() !== $centre->getId()) {
                return $this->api->forbidden('Cet étudiant n\'appartient pas à votre centre');
            }

            // Vérifier que le niveau de l'étudiant est éligible
            if (!in_array($etudiant->getNiveau()->getCode(), Vorbereitung::NIVEAUX_ELIGIBLES)) {
                return $this->api->error(
                    'Cet étudiant est au niveau ' . $etudiant->getNiveau()->getCode() .
                    '. Seuls les niveaux B1, B2 et C1 sont éligibles au Vorbereitung.'
                );
            }

            // Vérifier qu'il n'est pas déjà inscrit au même examen et niveau
            $dejaInscrit = $this->vorbereitungRepo->findOneBy([
                'etudiant'     => $etudiant,
                'examen'       => $data['examen'],
                'niveauExamen' => strtoupper($data['niveauExamen']),
                'statut'       => 'en_preparation',
            ]);

            if ($dejaInscrit) {
                return $this->api->error(
                    'Cet étudiant est déjà inscrit en préparation ' .
                    strtoupper($data['examen']) . ' ' . strtoupper($data['niveauExamen'])
                );
            }

            $vorbereitung->setEtudiant($etudiant);

            // Marquer l'étudiant comme Vorbereitung
            $etudiant->setEstVorbereitung(true);
        }

        // ── Participant externe ───────────────────────────────
        if ($data['typeParticipant'] === 'externe') {
            if (empty($data['nomExterne'])) {
                return $this->api->error('Le nom est obligatoire pour un participant externe');
            }

            $vorbereitung->setNomExterne($data['nomExterne']);
            $vorbereitung->setCentreProvenance($data['centreProvenance'] ?? null);
        }

        $this->em->persist($vorbereitung);
        $this->em->flush();

        return $this->api->success(
            $this->formatVorbereitung($vorbereitung),
            'Inscription Vorbereitung enregistrée',
            201
        );
    }

    // ── PATCH /api/centre/vorbereitung/{id}/statut ────────────
    // Mettre à jour le résultat après l'examen
    #[Route('/{id}/statut', name: 'centre_vorbereitung_statut', methods: ['PATCH'])]
    public function updateStatut(int $id, Request $request): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        $vorbereitung = $this->vorbereitungRepo->find($id);

        if (!$vorbereitung) {
            return $this->api->notFound('Inscription Vorbereitung introuvable');
        }

        if ($vorbereitung->getCentre()->getId() !== $centre->getId()) {
            return $this->api->forbidden('Accès non autorisé');
        }

        $data = json_decode($request->getContent(), true);

        if (empty($data['statut'])) {
            return $this->api->error('Le statut est obligatoire');
        }

        $statutsValides = ['en_preparation', 'passe', 'reussi', 'echoue'];
        if (!in_array($data['statut'], $statutsValides)) {
            return $this->api->error(
                'Statut invalide. Valeurs : ' . implode(', ', $statutsValides)
            );
        }

        $vorbereitung->setStatut($data['statut']);

        if (!empty($data['notes'])) {
            $vorbereitung->setNotes($data['notes']);
        }

        // Si l'étudiant interne a terminé sa préparation
        // et qu'il n'a plus d'autres inscriptions actives
        // on remet estVorbereitung à false
        if ($vorbereitung->isInterne() && $vorbereitung->getEtudiant()) {
            $etudiant             = $vorbereitung->getEtudiant();
            $autresInscriptions   = $this->vorbereitungRepo->findBy([
                'etudiant' => $etudiant,
                'statut'   => 'en_preparation',
            ]);

            if (count($autresInscriptions) === 0) {
                $etudiant->setEstVorbereitung(false);
            }
        }

        $this->em->flush();

        return $this->api->success(
            $this->formatVorbereitung($vorbereitung),
            'Statut mis à jour : ' . $data['statut']
        );
    }

    // ── DELETE /api/centre/vorbereitung/{id} ──────────────────
    #[Route('/{id}', name: 'centre_vorbereitung_delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        /** @var \App\Entity\User $user */
        $user   = $this->getUser();
        $centre = $user->getCentre();

        $vorbereitung = $this->vorbereitungRepo->find($id);

        if (!$vorbereitung) {
            return $this->api->notFound('Inscription introuvable');
        }

        if ($vorbereitung->getCentre()->getId() !== $centre->getId()) {
            return $this->api->forbidden('Accès non autorisé');
        }

        // Remettre estVorbereitung à false si plus d'inscriptions actives
        if ($vorbereitung->isInterne() && $vorbereitung->getEtudiant()) {
            $etudiant           = $vorbereitung->getEtudiant();
            $autresInscriptions = $this->vorbereitungRepo->findBy([
                'etudiant' => $etudiant,
                'statut'   => 'en_preparation',
            ]);

            if (count($autresInscriptions) <= 1) {
                $etudiant->setEstVorbereitung(false);
            }
        }

        $this->em->remove($vorbereitung);
        $this->em->flush();

        return $this->api->success(null, 'Inscription supprimée');
    }

    // ── Helpers ───────────────────────────────────────────────

    private function formatVorbereitung(Vorbereitung $v): array
    {
        return [
            'id'               => $v->getId(),
            'typeParticipant'  => $v->getTypeParticipant(),
            'participant'      => [
                'nom'              => $v->getNomParticipant(),
                'centreProvenance' => $v->getCentreProvenance(),
                'etudiantId'       => $v->getEtudiant()?->getId(),
                'niveauEtudiant'   => $v->getEtudiant()?->getNiveau()->getCode(),
            ],
            'examen'           => $v->getExamen(),
            'examenLibelle'    => $this->getExamenLibelle($v->getExamen()),
            'niveauExamen'     => $v->getNiveauExamen(),
            'prix'             => $v->getPrix(),
            'dateExamen'       => $v->getDateExamen()?->format('Y-m-d'),
            'statut'           => $v->getStatut(),
            'statutLibelle'    => $this->getStatutLibelle($v->getStatut()),
            'notes'            => $v->getNotes(),
            'centre'           => [
                'id'  => $v->getCentre()->getId(),
                'nom' => $v->getCentre()->getNom(),
            ],
            'enregistrePar'    => $v->getEnregistrePar()->getNom(),
            'createdAt'        => $v->getCreatedAt()->format('Y-m-d H:i:s'),
        ];
    }

    private function getExamenLibelle(string $examen): string
    {
        return match($examen) {
            'goethe' => 'Goethe-Zertifikat',
            'ecl'    => 'ECL (European Certificate Level)',
            'telc'   => 'TELC (The European Language Certificates)',
            'osd'    => 'ÖSD (Österreichisches Sprachdiplom)',
            default  => strtoupper($examen),
        };
    }

    private function getStatutLibelle(string $statut): string
    {
        return match($statut) {
            'en_preparation' => 'En préparation',
            'passe'          => 'Examen passé',
            'reussi'         => 'Réussi ✓',
            'echoue'         => 'Échoué ✗',
            default          => $statut,
        };
    }
}