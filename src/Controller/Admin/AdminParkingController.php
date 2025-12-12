<?php

namespace App\Controller\Admin;

use App\Entity\Parking;
use App\Entity\User;
use App\Repository\ParkingRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface;

#[Route('/admin/parkings', name: 'app_admin_parking_')]
class AdminParkingController extends AbstractController
{
    private ParkingRepository $parkingRepository;
    private UserRepository $userRepository;
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;

    public function __construct(
        ParkingRepository $parkingRepository,
        UserRepository $userRepository,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger
    ) {
        $this->parkingRepository = $parkingRepository;
        $this->userRepository = $userRepository;
        $this->entityManager = $entityManager;
        $this->logger = $logger;
    }

    /**
     * Liste des parkings
     */
    #[Route("/", name: "index", methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $page = $request->query->getInt('page', 1);
        $limit = 20;
        $city = $request->query->get('city', '');

        try {
            $allParkings = $this->parkingRepository->findAll();
            
            // Filtrer par ville si nécessaire
            if ($city) {
                $allParkings = array_filter($allParkings, fn($p) => $p->getCity() === $city);
            }

            $total = count($allParkings);
            $pages = ceil($total / $limit);
            $offset = ($page - 1) * $limit;
            $parkings = array_slice($allParkings, $offset, $limit);

            // Récupérer les villes distinctes
            $cities = [];
            foreach ($this->parkingRepository->findAll() as $parking) {
                $cities[$parking->getCity()] = true;
            }
            $cities = array_keys($cities);

            return $this->render('admin/parking/index.html.twig', [
                'parkings' => $parkings,
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => $pages,
                'cities' => $cities,
                'selectedCity' => $city,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des parkings', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors du chargement des parkings');
            return $this->redirectToRoute('app_admin_dashboard');
        }
    }

    /**
     * Voir les détails d'un parking
     */
    #[Route("/{id}", name: "show", methods: ['GET'], priority: -1)]
    public function show(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $parking = $this->parkingRepository->find($id);

            if (!$parking) {
                throw $this->createNotFoundException('Parking non trouvé');
            }

            return $this->render('admin/parking/show.html.twig', [
                'parking' => $parking,
                'occupancyRate' => $parking->getOccupancyRate(),
            ]);
        } catch (\Exception $e) {
            $this->addFlash('error', 'Parking non trouvé');
            return $this->redirectToRoute('app_admin_parking_index');
        }
    }

    /**
     * Créer un nouveau parking
     */
    #[Route("/new", name: "new", methods: ['GET', 'POST'], priority: 1)]
    public function new(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        // Récupérer les propriétaires potentiels (users avec ROLE_PARKING_OWNER)
        $allUsers = $this->userRepository->findAll();
        $owners = array_filter($allUsers, function($user) {
            return in_array('ROLE_PARKING_OWNER', $user->getRoles());
        });

        if ($request->isMethod('POST')) {
            return $this->handleParkingCreation($request, array_values($owners));
        }

        return $this->render('admin/parking/new.html.twig', [
            'owners' => array_values($owners),
        ]);
    }

    /**
     * Traiter la création d'un parking
     */
    private function handleParkingCreation(Request $request, array $owners): Response
    {
        $data = $request->request->all();

        $errors = [];

        if (empty($data['name'])) {
            $errors['name'] = 'Le nom est requis';
        }
        if (empty($data['address'])) {
            $errors['address'] = 'L\'adresse est requise';
        }
        if (empty($data['city'])) {
            $errors['city'] = 'La ville est requise';
        }
        if (empty($data['latitude'])) {
            $errors['latitude'] = 'La latitude est requise';
        }
        if (empty($data['longitude'])) {
            $errors['longitude'] = 'La longitude est requise';
        }
        if (empty($data['totalSpaces'])) {
            $errors['totalSpaces'] = 'Le nombre d\'espaces est requis';
        }
        if (empty($data['hourlyRate'])) {
            $errors['hourlyRate'] = 'Le tarif horaire est requis';
        }

        if (!empty($errors)) {
            return $this->render('admin/parking/new.html.twig', [
                'owners' => $owners,
                'errors' => $errors,
                'data' => $data,
            ]);
        }

        try {
            $owner = $this->userRepository->find($data['owner_id']);
            if (!$owner) {
                throw new \Exception('Propriétaire non trouvé');
            }

            $parking = new Parking();
            $parking->setName($data['name']);
            $parking->setDescription($data['description'] ?? null);
            $parking->setAddress($data['address']);
            $parking->setCity($data['city']);
            $parking->setPostalCode($data['postalCode'] ?? '');
            $parking->setLatitude($data['latitude']);
            $parking->setLongitude($data['longitude']);
            $parking->setTotalSpaces((int)$data['totalSpaces']);
            $parking->setAvailableSpaces((int)$data['totalSpaces']);
            $parking->setHourlyRate($data['hourlyRate']);
            $parking->setDailyRate($data['dailyRate'] ?? null);
            $parking->setMonthlyRate($data['monthlyRate'] ?? null);
            $parking->setOwner($owner);
            $parking->setIsActive(isset($data['isActive']));
            $parking->setHasCamera(isset($data['hasCamera']));
            $parking->setHasEVCharging(isset($data['hasEVCharging']));
            $parking->setOpeningTime(new \DateTime($data['openingTime'] ?? '08:00'));
            $parking->setClosingTime(new \DateTime($data['closingTime'] ?? '20:00'));

            $this->entityManager->persist($parking);
            $this->entityManager->flush();

            $this->logger->info('Parking créé', [
                'parkingId' => $parking->getId(),
                'name' => $parking->getName()
            ]);

            $this->addFlash('success', 'Parking créé avec succès');
            return $this->redirectToRoute('app_admin_parking_show', ['id' => $parking->getId()]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la création du parking', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors de la création: ' . $e->getMessage());
            return $this->redirectToRoute('app_admin_parking_new');
        }
    }

    /**
     * Éditer un parking
     */
    #[Route("/{id}/edit", name: "edit", methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $parking = $this->parkingRepository->find($id);

            if (!$parking) {
                throw $this->createNotFoundException('Parking non trouvé');
            }

            $allUsers = $this->userRepository->findAll();
            $owners = array_filter($allUsers, function($user) {
                return in_array('ROLE_PARKING_OWNER', $user->getRoles());
            });

            if ($request->isMethod('POST')) {
                return $this->handleParkingUpdate($parking, $request, array_values($owners));
            }

            return $this->render('admin/parking/edit.html.twig', [
                'parking' => $parking,
                'owners' => array_values($owners),
            ]);
        } catch (\Exception $e) {
            $this->addFlash('error', 'Parking non trouvé');
            return $this->redirectToRoute('app_admin_parking_index');
        }
    }

    /**
     * Traiter la mise à jour d'un parking
     */
    private function handleParkingUpdate(Parking $parking, Request $request, array $owners): Response
    {
        $data = $request->request->all();

        try {
            if (!empty($data['name'])) $parking->setName($data['name']);
            if (isset($data['description'])) $parking->setDescription($data['description']);
            if (!empty($data['address'])) $parking->setAddress($data['address']);
            if (!empty($data['city'])) $parking->setCity($data['city']);
            if (!empty($data['postalCode'])) $parking->setPostalCode($data['postalCode']);
            if (!empty($data['latitude'])) $parking->setLatitude($data['latitude']);
            if (!empty($data['longitude'])) $parking->setLongitude($data['longitude']);
            if (!empty($data['hourlyRate'])) $parking->setHourlyRate($data['hourlyRate']);
            if (isset($data['dailyRate'])) $parking->setDailyRate($data['dailyRate']);
            if (isset($data['monthlyRate'])) $parking->setMonthlyRate($data['monthlyRate']);
            
            $parking->setIsActive(isset($data['isActive']));
            $parking->setHasCamera(isset($data['hasCamera']));
            $parking->setHasEVCharging(isset($data['hasEVCharging']));

            $this->entityManager->persist($parking);
            $this->entityManager->flush();

            $this->logger->info('Parking mis à jour', [
                'parkingId' => $parking->getId()
            ]);

            $this->addFlash('success', 'Parking mis à jour avec succès');
            return $this->redirectToRoute('app_admin_parking_show', ['id' => $parking->getId()]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la mise à jour', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors de la mise à jour');
            return $this->redirectToRoute('app_admin_parking_edit', ['id' => $parking->getId()]);
        }
    }

    /**
     * Désactiver un parking
     */
    #[Route("/{id}/deactivate", name: "deactivate", methods: ['POST'])]
    public function deactivate(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $parking = $this->parkingRepository->find($id);

            if (!$parking) {
                throw $this->createNotFoundException('Parking non trouvé');
            }

            $parking->setIsActive(false);
            $this->entityManager->persist($parking);
            $this->entityManager->flush();

            $this->logger->info('Parking désactivé', [
                'parkingId' => $parking->getId()
            ]);

            $this->addFlash('success', 'Parking désactivé');
            return $this->redirectToRoute('app_admin_parking_show', ['id' => $parking->getId()]);

        } catch (\Exception $e) {
            $this->addFlash('error', 'Erreur lors de la désactivation');
            return $this->redirectToRoute('app_admin_parking_index');
        }
    }

    /**
     * Supprimer un parking
     */
    #[Route("/{id}/delete", name: "delete", methods: ['POST'])]
    public function delete(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $parking = $this->parkingRepository->find($id);

            if (!$parking) {
                throw $this->createNotFoundException('Parking non trouvé');
            }

            $this->entityManager->remove($parking);
            $this->entityManager->flush();

            $this->logger->info('Parking supprimé', [
                'parkingId' => $id
            ]);

            $this->addFlash('success', 'Parking supprimé');
            return $this->redirectToRoute('app_admin_parking_index');

        } catch (\Exception $e) {
            $this->addFlash('error', 'Erreur lors de la suppression');
            return $this->redirectToRoute('app_admin_parking_index');
        }
    }

    /**
     * API - Liste des parkings
     */
    #[Route("/api/list", name: "api_list", methods: ['GET'], priority: 1)]
    public function apiList(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 20);

        try {
            $allParkings = $this->parkingRepository->findAll();
            $offset = ($page - 1) * $limit;
            $parkings = array_slice($allParkings, $offset, $limit);

            return $this->json([
                'success' => true,
                'page' => $page,
                'limit' => $limit,
                'data' => array_map(fn($p) => [
                    'id' => $p->getId(),
                    'name' => $p->getName(),
                    'city' => $p->getCity(),
                    'totalSpaces' => $p->getTotalSpaces(),
                    'availableSpaces' => $p->getAvailableSpaces(),
                    'occupancyRate' => $p->getOccupancyRate(),
                    'isActive' => $p->isActive(),
                ], $parkings)
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la récupération'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}