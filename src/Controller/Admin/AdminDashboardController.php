<?php

namespace App\Controller\Admin;

use App\Entity\Centre;
use App\Entity\Etudiant;
use App\Entity\SortieCaisse;
use App\Entity\Niveau;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin/dashboard')]
class AdminDashboardController extends AbstractController
{
    public function __construct(
        private ApiResponseService $api,
        private EntityManagerInterface $em
    ) {}

    #[Route('', name: 'admin_dashboard_stats', methods: ['GET'])]
    public function index(): JsonResponse
    {
        $centres = $this->em->getRepository(Centre::class)->findAll();
        
        $totalStudents = 0;
        $totalRevenue = 0.0;
        $totalDue = 0.0;
        $activeAlerts = 0;

        $centresData = [];
        $caByCenter = [];
        $studentsByLevel = [];

        foreach ($centres as $centre) {
            $etudiants = $this->em->getRepository(Etudiant::class)->findBy(['centre' => $centre]);
            $centreStudentCount = count($etudiants);
            
            $centreRevenue = 0.0;
            $centreDue = 0.0;
            $centreAlerts = 0;

            // Stats par niveau pour le centre
            $centreLevels = [
                'A1' => 0, 'A2' => 0, 'B1' => 0, 'B2' => 0, 'C1' => 0
            ];

            foreach ($etudiants as $etudiant) {
                $totalStudents++;
                $centreRevenue += (float)$etudiant->getMontantAvance();
                $centreDue += (float)$etudiant->getMontantRestant();

                if ($etudiant->getStatutPaiement() === 'en_retard') {
                    $centreAlerts++;
                    $activeAlerts++;
                }

                $niveauCode = $etudiant->getNiveau() ? $etudiant->getNiveau()->getCode() : null;
                if ($niveauCode) {
                    $studentsByLevel[$niveauCode] = ($studentsByLevel[$niveauCode] ?? 0) + 1;
                    if (isset($centreLevels[$niveauCode])) {
                        $centreLevels[$niveauCode]++;
                    }
                }
            }

            $totalRevenue += $centreRevenue;
            $totalDue += $centreDue;

            $caByCenter[] = [
                'name' => $centre->getNom(),
                'encaissé' => $centreRevenue,
                'créances' => $centreDue
            ];

            $centresData[] = [
                'id' => $centre->getId(),
                'name' => $centre->getNom(),
                'location' => $centre->getVille(),
                'managerName' => $centre->getTelephone() ?? 'Responsable',
                'studentCount' => $centreStudentCount,
                'totalRevenue' => $centreRevenue,
                'totalDue' => $centreDue,
                'activeAlerts' => $centreAlerts,
                'levels' => $centreLevels
            ];
        }

        // Get latest alerts (students in retard)
        $alertStudents = $this->em->getRepository(Etudiant::class)->findBy(
            ['statutPaiement' => 'en_retard'],
            ['createdAt' => 'DESC'],
            10
        );

        $alertsData = [];
        foreach ($alertStudents as $s) {
            $alertsData[] = [
                'id' => $s->getId(),
                'name' => $s->getNom(),
                'centerId' => $s->getCentre()->getId(),
                'centerName' => $s->getCentre()->getNom(),
                'currentLevel' => $s->getNiveau() ? $s->getNiveau()->getCode() : 'N/A',
                'totalDue' => (float)$s->getMontantRestant(),
                'totalPaid' => 0, // already reflected in totalDue as remaining
                'paymentStatus' => 'En retard'
            ];
        }

        return $this->api->success([
            'stats' => [
                'totalStudents' => $totalStudents,
                'totalRevenue' => $totalRevenue,
                'totalDue' => $totalDue,
                'activeAlerts' => $activeAlerts,
                'totalCenters' => count($centres),
                'studentsByLevel' => $studentsByLevel
            ],
            'caByCenter' => $caByCenter,
            'centres' => $centresData,
            'alerts' => $alertsData
        ]);
    }
}
