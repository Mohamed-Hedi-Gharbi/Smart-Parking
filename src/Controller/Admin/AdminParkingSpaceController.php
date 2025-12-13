<?php

namespace App\Controller\Admin;

use App\Entity\Parking;
use App\Entity\ParkingSpace;
use App\Repository\ParkingRepository;
use App\Repository\ParkingSpaceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface;

#[Route('/admin/parking-spaces', name: 'app_admin_parking_space_')]
class AdminParkingSpaceController extends AbstractController
{
    private ParkingSpaceRepository $parkingSpaceRepository;
    private ParkingRepository $parkingRepository;
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;

    public function __construct(
        ParkingSpaceRepository $parkingSpaceRepository,
        ParkingRepository $parkingRepository,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger
    ) {
        $this->parkingSpaceRepository = $parkingSpaceRepository;
        $this->parkingRepository = $parkingRepository;
        $this->entityManager = $entityManager;
        $this->logger = $logger;
    }

    /**
     * Liste des places pour un parking
     */
    #[Route('/parking/{parkingId}', name: 'list', methods: ['GET'])]
    public function list(string $parkingId): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $parking = $this->parkingRepository->find($parkingId);

            if (!$parking) {
                throw $this->createNotFoundException('Parking non trouvé');
            }

            $spaces = $this->parkingSpaceRepository->findBy(['parking' => $parking]);

            // Statistiques
            $stats = [
                'total' => count($spaces),
                'available' => 0,
                'occupied' => 0,
                'reserved' => 0,
                'maintenance' => 0,
            ];

            foreach ($spaces as $space) {
                $stats[$space->getStatus()]++;
            }

            return $this->render('admin/parking_space/list.html.twig', [
                'parking' => $parking,
                'spaces' => $spaces,
                'stats' => $stats,
            ]);
        } catch (\Exception $e) {
            $this->addFlash('error', 'Erreur lors du chargement des places');
            return $this->redirectToRoute('app_admin_parking_index');
        }
    }

    /**
     * Créer une nouvelle place
     */
    #[Route('/parking/{parkingId}/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(string $parkingId, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $parking = $this->parkingRepository->find($parkingId);

            if (!$parking) {
                throw $this->createNotFoundException('Parking non trouvé');
            }

            if ($request->isMethod('POST')) {
                return $this->handleSpaceCreation($parking, $request);
            }

            return $this->render('admin/parking_space/new.html.twig', [
                'parking' => $parking,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de l\'accès au formulaire de création', [
                'error' => $e->getMessage(),
                'parkingId' => $parkingId
            ]);
            
            $this->addFlash('error', '❌ Impossible d\'accéder au formulaire de création : ' . $e->getMessage());
            return $this->redirectToRoute('app_admin_parking_index');
        }
    }

    /**
     * Créer plusieurs places en masse
     */
    #[Route('/parking/{parkingId}/bulk-create', name: 'bulk_create', methods: ['GET', 'POST'])]
    public function bulkCreate(string $parkingId, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $parking = $this->parkingRepository->find($parkingId);

            if (!$parking) {
                throw $this->createNotFoundException('Parking non trouvé');
            }

            if ($request->isMethod('POST')) {
                return $this->handleBulkSpaceCreation($parking, $request);
            }

            return $this->render('admin/parking_space/bulk_create.html.twig', [
                'parking' => $parking,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de l\'accès au formulaire de création en masse', [
                'error' => $e->getMessage(),
                'parkingId' => $parkingId
            ]);
            
            $this->addFlash('error', '❌ Impossible d\'accéder au formulaire de création en masse : ' . $e->getMessage());
            return $this->redirectToRoute('app_admin_parking_space_list', ['parkingId' => $parkingId]);
        }
    }

    /**
     * Traiter la création d'une place
     */
    private function handleSpaceCreation(Parking $parking, Request $request): Response
    {
        $data = $request->request->all();

        $errors = [];

        if (empty($data['spaceNumber'])) {
            $errors['spaceNumber'] = 'Le numéro de place est requis';
        }
        if (empty($data['floor'])) {
            $errors['floor'] = 'L\'étage est requis';
        }

        if (!empty($errors)) {
            return $this->render('admin/parking_space/new.html.twig', [
                'parking' => $parking,
                'errors' => $errors,
                'data' => $data,
            ]);
        }

        try {
            $space = new ParkingSpace();
            $space->setSpaceNumber($data['spaceNumber']);
            $space->setFloor($data['floor']);
            $space->setSection($data['section'] ?? null);
            $space->setType($data['type'] ?? null);
            $space->setParking($parking);
            $space->setStatus($data['status'] ?? ParkingSpace::STATUS_AVAILABLE);
            $space->setIsHandicapAccessible(isset($data['isHandicapAccessible']));
            $space->setIsEVCharging(isset($data['isEVCharging']));

            $this->entityManager->persist($space);
            $this->entityManager->flush();

            $this->logger->info('Place créée', [
                'spaceId' => $space->getId(),
                'parkingId' => $parking->getId(),
            ]);

            $this->addFlash('success', 'Place créée avec succès');
            return $this->redirectToRoute('app_admin_parking_space_list', ['parkingId' => $parking->getId()]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la création de la place', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $this->addFlash('error', '❌ Erreur lors de la création de la place : ' . $e->getMessage());
            return $this->redirectToRoute('app_admin_parking_space_new', ['parkingId' => $parking->getId()]);
        }
    }

    /**
     * Traiter la création en masse de places
     */
    private function handleBulkSpaceCreation(Parking $parking, Request $request): Response
    {
        $data = $request->request->all();

        try {
            $floor = $data['floor'] ?? 'RDC';
            $section = $data['section'] ?? null;
            $startNumber = (int)($data['startNumber'] ?? 1);
            $count = (int)($data['count'] ?? 10);
            $prefix = $data['prefix'] ?? '';
            $type = $data['type'] ?? null;
            $isHandicapAccessible = isset($data['isHandicapAccessible']);
            $isEVCharging = isset($data['isEVCharging']);

            $created = 0;
            for ($i = 0; $i < $count; $i++) {
                $spaceNumber = $prefix . ($startNumber + $i);

                // Vérifier si la place existe déjà
                $existing = $this->parkingSpaceRepository->findOneBy([
                    'parking' => $parking,
                    'spaceNumber' => $spaceNumber,
                ]);

                if ($existing) {
                    continue; // Sauter si existe déjà
                }

                $space = new ParkingSpace();
                $space->setSpaceNumber($spaceNumber);
                $space->setFloor($floor);
                $space->setSection($section);
                $space->setType($type);
                $space->setParking($parking);
                $space->setStatus(ParkingSpace::STATUS_AVAILABLE);
                $space->setIsHandicapAccessible($isHandicapAccessible);
                $space->setIsEVCharging($isEVCharging);

                $this->entityManager->persist($space);
                $created++;
            }

            $this->entityManager->flush();

            $this->logger->info('Places créées en masse', [
                'parkingId' => $parking->getId(),
                'count' => $created,
            ]);

            $this->addFlash('success', "$created place(s) créée(s) avec succès");
            return $this->redirectToRoute('app_admin_parking_space_list', ['parkingId' => $parking->getId()]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la création en masse', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'parkingId' => $parking->getId()
            ]);

            $this->addFlash('error', '❌ Erreur lors de la création en masse des places : ' . $e->getMessage());
            return $this->redirectToRoute('app_admin_parking_space_bulk_create', ['parkingId' => $parking->getId()]);
        }
    }

    /**
     * Éditer une place
     */
    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $space = $this->parkingSpaceRepository->find($id);

            if (!$space) {
                throw $this->createNotFoundException('Place non trouvée');
            }

            if ($request->isMethod('POST')) {
                return $this->handleSpaceUpdate($space, $request);
            }

            return $this->render('admin/parking_space/edit.html.twig', [
                'space' => $space,
                'parking' => $space->getParking(),
            ]);
        } catch (\Exception $e) {
            $this->addFlash('error', 'Place non trouvée');
            return $this->redirectToRoute('app_admin_parking_index');
        }
    }

    /**
     * Traiter la mise à jour d'une place
     */
    private function handleSpaceUpdate(ParkingSpace $space, Request $request): Response
    {
        $data = $request->request->all();

        try {
            if (!empty($data['spaceNumber'])) $space->setSpaceNumber($data['spaceNumber']);
            if (!empty($data['floor'])) $space->setFloor($data['floor']);
            if (isset($data['section'])) $space->setSection($data['section']);
            if (isset($data['type'])) $space->setType($data['type']);
            if (!empty($data['status'])) $space->setStatus($data['status']);
            
            $space->setIsHandicapAccessible(isset($data['isHandicapAccessible']));
            $space->setIsEVCharging(isset($data['isEVCharging']));

            $this->entityManager->persist($space);
            $this->entityManager->flush();

            $this->logger->info('Place mise à jour', [
                'spaceId' => $space->getId()
            ]);

            $this->addFlash('success', 'Place mise à jour avec succès');
            return $this->redirectToRoute('app_admin_parking_space_list', ['parkingId' => $space->getParking()->getId()]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la mise à jour', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors de la mise à jour');
            return $this->redirectToRoute('app_admin_parking_space_edit', ['id' => $space->getId()]);
        }
    }

    /**
     * Supprimer une place
     */
    #[Route('/{id}/delete', name: 'delete', methods: ['POST'])]
    public function delete(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $space = $this->parkingSpaceRepository->find($id);

            if (!$space) {
                throw $this->createNotFoundException('Place non trouvée');
            }

            $parkingId = $space->getParking()->getId();

            $this->entityManager->remove($space);
            $this->entityManager->flush();

            $this->logger->info('Place supprimée', [
                'spaceId' => $id
            ]);

            $this->addFlash('success', 'Place supprimée');
            return $this->redirectToRoute('app_admin_parking_space_list', ['parkingId' => $parkingId]);

        } catch (\Exception $e) {
            $this->addFlash('error', 'Erreur lors de la suppression');
            return $this->redirectToRoute('app_admin_parking_index');
        }
    }

    /**
     * Changer le statut d'une place
     */
    #[Route('/{id}/change-status', name: 'change_status', methods: ['POST'])]
    public function changeStatus(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $space = $this->parkingSpaceRepository->find($id);

            if (!$space) {
                throw $this->createNotFoundException('Place non trouvée');
            }

            $status = $request->request->get('status');
            $space->setStatus($status);

            $this->entityManager->persist($space);
            $this->entityManager->flush();

            $this->logger->info('Statut de place changé', [
                'spaceId' => $id,
                'newStatus' => $status
            ]);

            return $this->json([
                'success' => true,
                'message' => 'Statut mis à jour',
                'status' => $status
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors du changement de statut'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
