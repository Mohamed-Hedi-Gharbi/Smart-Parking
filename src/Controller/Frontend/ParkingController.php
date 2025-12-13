<?php

namespace App\Controller\Frontend;

use App\Entity\Parking;
use App\Repository\ParkingRepository;
use App\Repository\ParkingSpaceRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface;

#[Route('/parkings', name: 'app_parking_')]
class ParkingController extends AbstractController
{
    private ParkingRepository $parkingRepository;
    private ParkingSpaceRepository $parkingSpaceRepository;
    private LoggerInterface $logger;

    public function __construct(
        ParkingRepository $parkingRepository,
        ParkingSpaceRepository $parkingSpaceRepository,
        LoggerInterface $logger
    ) {
        $this->parkingRepository = $parkingRepository;
        $this->parkingSpaceRepository = $parkingSpaceRepository;
        $this->logger = $logger;
    }

    /**
     * Liste des parkings
     * 
    */
    #[Route("/", name: "index", methods: ['GET'])]
    public function index(Request $request): Response
    {
        $page = $request->query->getInt('page', 1);
        $limit = 12;

        // Récupérer les filtres
        $filters = [
            'city' => $request->query->get('city'),
            'minPrice' => $request->query->get('minPrice'),
            'maxPrice' => $request->query->get('maxPrice'),
            'hasCamera' => $request->query->get('hasCamera') === 'on',
            'hasEVCharging' => $request->query->get('hasEVCharging') === 'on',
            'availableOnly' => $request->query->get('availableOnly') === 'on',
        ];

        // Nettoyer les filtres vides
        $filters = array_filter($filters, fn($v) => $v !== null && $v !== '' && $v !== false);

        try {
            $parkings = $this->parkingRepository->searchParkings($filters, $page, $limit);
            $total = $this->parkingRepository->countSearchResults($filters);
            $pages = ceil($total / $limit);

            // Récupérer les villes pour le filtre
            $cities = $this->parkingRepository->findDistinctCities();

            return $this->render('frontend/parkings/index.html.twig', [
                'parkings' => $parkings,
                'currentPage' => $page,
                'totalPages' => $pages,
                'totalResults' => $total,
                'cities' => $cities,
                'filters' => $filters,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des parkings', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors du chargement des parkings');
            return $this->redirectToRoute('app_home');
        }
    }

    /**
     * Détails d'un parking
     * 
    */
    #[Route("/{id}", name: "show", methods: ['GET'])]
    public function show(string $id): Response
    {
        try {
            $parking = $this->parkingRepository->find($id);

            if (!$parking || !$parking->isActive()) {
                throw $this->createNotFoundException('Parking non trouvé');
            }

            // Récupérer les espaces de stationnement
            $spaces = $this->parkingSpaceRepository->findByParking($parking);
            $availableSpaces = $this->parkingSpaceRepository->findAvailableByParking($parking);
            $handicapSpaces = $this->parkingSpaceRepository->findHandicapAccessible($parking);
            $evSpaces = $this->parkingSpaceRepository->findEVChargingSpaces($parking);

            return $this->render('frontend/parkings/show.html.twig', [
                'parking' => $parking,
                'totalSpaces' => count($spaces),
                'availableSpaces' => count($availableSpaces),
                'handicapSpaces' => count($handicapSpaces),
                'evSpaces' => count($evSpaces),
                'occupancyRate' => $parking->getOccupancyRate(),
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération du parking', [
                'parkingId' => $id,
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors du chargement du parking');
            return $this->redirectToRoute('app_parking_index');
        }
    }

    /**
     * Recherche rapide de parkings (AJAX)
     * 
    */
    #[Route("/search", name: "search", methods: ['GET'])]
    public function search(Request $request): Response
    {
        $query = $request->query->get('q', '');
        $city = $request->query->get('city', '');

        if (strlen($query) < 2 && strlen($city) < 2) {
            return $this->json([
                'results' => [],
                'message' => 'Veuillez entrer au moins 2 caractères'
            ]);
        }

        try {
            $filters = [];
            if ($city) {
                $filters['city'] = $city;
            }

            $parkings = $this->parkingRepository->searchParkings($filters, 1, 10);

            return $this->json([
                'success' => true,
                'results' => array_map(fn($p) => [
                    'id' => $p->getId(),
                    'name' => $p->getName(),
                    'city' => $p->getCity(),
                    'address' => $p->getAddress(),
                    'availableSpaces' => $p->getAvailableSpaces(),
                    'hourlyRate' => $p->getHourlyRate(),
                ], $parkings)
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la recherche'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Parkings à proximité
     * 
    */
    #[Route("/nearby", name: "nearby", methods: ['GET'])]
    public function nearby(Request $request): Response
    {
        $latitude = $request->query->get('lat');
        $longitude = $request->query->get('lng');
        $radius = $request->query->getInt('radius', 5);

        if (!$latitude || !$longitude) {
            return $this->json([
                'error' => 'Latitude et longitude requises'
            ], Response::HTTP_BAD_REQUEST);
        }

        try {
            $parkings = $this->parkingRepository->findNearby(
                (float)$latitude,
                (float)$longitude,
                (float)$radius
            );

            return $this->json([
                'success' => true,
                'count' => count($parkings),
                'results' => array_map(fn($p) => [
                    'id' => $p->getId(),
                    'name' => $p->getName(),
                    'latitude' => $p->getLatitude(),
                    'longitude' => $p->getLongitude(),
                    'availableSpaces' => $p->getAvailableSpaces(),
                    'hourlyRate' => $p->getHourlyRate(),
                ], $parkings)
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la recherche'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Parking le plus occupé
     * 
    */
    #[Route("/popular", name: "popular", methods: ['GET'])]
    public function popular(): Response
    {
        try {
            $mostOccupied = $this->parkingRepository->findMostOccupied();

            if (!$mostOccupied) {
                return $this->json([
                    'message' => 'Aucun parking disponible'
                ]);
            }

            return $this->render('frontend/parkings/show.html.twig', [
                'parking' => $mostOccupied,
                'occupancyRate' => $mostOccupied->getOccupancyRate(),
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération du parking populaire', [
                'error' => $e->getMessage()
            ]);

            return $this->redirectToRoute('app_parking_index');
        }
    }

    /**
     * API - Détails d'un parking (JSON)
     * 
    */
    #[Route("/api/{id}", name: "api_show", methods: ['GET'])]
    public function apiShow(string $id): Response
    {
        try {
            $parking = $this->parkingRepository->find($id);

            if (!$parking) {
                return $this->json([
                    'error' => 'Parking non trouvé'
                ], Response::HTTP_NOT_FOUND);
            }

            $availableSpaces = $this->parkingSpaceRepository->findAvailableByParking($parking);

            return $this->json([
                'success' => true,
                'data' => [
                    'id' => $parking->getId(),
                    'name' => $parking->getName(),
                    'address' => $parking->getAddress(),
                    'city' => $parking->getCity(),
                    'latitude' => $parking->getLatitude(),
                    'longitude' => $parking->getLongitude(),
                    'totalSpaces' => $parking->getTotalSpaces(),
                    'availableSpaces' => $parking->getAvailableSpaces(),
                    'hourlyRate' => $parking->getHourlyRate(),
                    'dailyRate' => $parking->getDailyRate(),
                    'monthlyRate' => $parking->getMonthlyRate(),
                    'hasCamera' => $parking->hasCamera(),
                    'hasLighting' => $parking->hasLighting(),
                    'hasEVCharging' => $parking->hasEVCharging(),
                    'occupancyRate' => $parking->getOccupancyRate(),
                ]
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la récupération'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * API - Liste des parkings avec filtres
     * 
    */
    #[Route("/api/search", name: "api_search", methods: ['GET'])]
    public function apiSearch(Request $request): Response
    {
        try {
            $page = $request->query->getInt('page', 1);
            $limit = $request->query->getInt('limit', 20);

            $filters = [
                'city' => $request->query->get('city'),
                'minPrice' => $request->query->get('minPrice'),
                'maxPrice' => $request->query->get('maxPrice'),
                'availableOnly' => $request->query->get('availableOnly') === 'true',
            ];

            $filters = array_filter($filters, fn($v) => $v !== null && $v !== '');

            $parkings = $this->parkingRepository->searchParkings($filters, $page, $limit);
            $total = $this->parkingRepository->countSearchResults($filters);

            return $this->json([
                'success' => true,
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => ceil($total / $limit),
                'data' => array_map(fn($p) => [
                    'id' => $p->getId(),
                    'name' => $p->getName(),
                    'city' => $p->getCity(),
                    'address' => $p->getAddress(),
                    'availableSpaces' => $p->getAvailableSpaces(),
                    'hourlyRate' => $p->getHourlyRate(),
                    'occupancyRate' => $p->getOccupancyRate(),
                ], $parkings)
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la recherche'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}