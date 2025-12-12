<?php

namespace App\Controller\Admin;

use App\Repository\AuditLogRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface;

#[Route('/admin/audit', name: 'app_admin_audit_')]
class AdminAuditController extends AbstractController
{
    private AuditLogRepository $auditLogRepository;
    private LoggerInterface $logger;

    public function __construct(
        AuditLogRepository $auditLogRepository,
        LoggerInterface $logger
    ) {
        $this->auditLogRepository = $auditLogRepository;
        $this->logger = $logger;
    }

    /**
     * Liste des logs d'audit
     */
    #[Route("/", name: "index", methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $page = $request->query->getInt('page', 1);
        $limit = 50;
        $action = $request->query->get('action', '');
        $entity = $request->query->get('entity', '');

        try {
            $logs = [];

            if ($action) {
                $logs = $this->auditLogRepository->findBy(['action' => $action], ['createdAt' => 'DESC']);
            } elseif ($entity) {
                $logs = $this->auditLogRepository->findBy(['entity' => $entity], ['createdAt' => 'DESC']);
            } else {
                $logs = $this->auditLogRepository->findBy([], ['createdAt' => 'DESC'], 500);
            }
            
            // Pagination manuelle
            $total = count($logs);
            $pages = ceil($total / $limit);
            $offset = ($page - 1) * $limit;
            $logs = array_slice($logs, $offset, $limit);

            return $this->render('admin/audit/index.html.twig', [
                'logs' => $logs,
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => $pages,
                'actionFilter' => $action,
                'entityFilter' => $entity,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des logs', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors du chargement des logs');
            return $this->redirectToRoute('app_admin_dashboard');
        }
    }

    /**
     * Détails d'un log d'audit
     */
    #[Route("/{id}", name: "show", methods: ['GET'])]
    public function show(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $log = $this->auditLogRepository->find($id);

            if (!$log) {
                throw $this->createNotFoundException('Log non trouvé');
            }

            return $this->render('admin/audit/show.html.twig', [
                'log' => $log,
            ]);
        } catch (\Exception $e) {
            $this->addFlash('error', 'Log non trouvé');
            return $this->redirectToRoute('app_admin_audit_index');
        }
    }

    /**
     * Logs par utilisateur
     */
    #[Route("/user/{userId}", name: "by_user", methods: ['GET'])]
    public function byUser(string $userId, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $page = $request->query->getInt('page', 1);
        $limit = 50;

        try {
            $logs = $this->auditLogRepository->findBy([], ['createdAt' => 'DESC'], 500);
            
            // Filtrer par utilisateur
            $logs = array_filter($logs, fn($l) => $l->getUser() && $l->getUser()->getId() === $userId);

            $total = count($logs);
            $pages = ceil($total / $limit);
            $offset = ($page - 1) * $limit;
            $logs = array_slice($logs, $offset, $limit);

            return $this->render('admin/audit/index.html.twig', [
                'logs' => $logs,
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => $pages,
                'userFilter' => $userId,
            ]);
        } catch (\Exception $e) {
            $this->addFlash('error', 'Erreur lors de la récupération des logs');
            return $this->redirectToRoute('app_admin_audit_index');
        }
    }

    /**
     * Rapport de sécurité
     */
    #[Route("/security-report", name: "security_report", methods: ['GET'])]
    public function securityReport(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $allLogs = $this->auditLogRepository->findBy([], ['createdAt' => 'DESC'], 1000);

            // Analyser les logs pour détecter les anomalies
            $failedLogins = array_filter($allLogs, fn($l) => $l->getAction() === 'LOGIN_FAILED');
            $suspiciousActivities = $this->analyzeLogs($allLogs);

            return $this->render('admin/audit/security_report.html.twig', [
                'failedLogins' => count($failedLogins),
                'suspiciousActivities' => $suspiciousActivities,
                'totalLogs' => count($allLogs),
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la génération du rapport', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors de la génération du rapport');
            return $this->redirectToRoute('app_admin_audit_index');
        }
    }

    /**
     * Analyser les logs pour détecter les anomalies
     */
    private function analyzeLogs(array $logs): array
    {
        $suspicious = [];

        foreach ($logs as $log) {
            // Détecter les multiples tentatives échouées
            if ($log->getStatusCode() === 401 || $log->getStatusCode() === 403) {
                $suspicious[] = [
                    'type' => 'Tentative d\'accès non autorisé',
                    'user' => $log->getUser()?->getEmail(),
                    'timestamp' => $log->getCreatedAt(),
                    'ip' => $log->getIpAddress(),
                ];
            }

            // Détecter les opérations sensibles
            if (in_array($log->getAction(), ['DELETE', 'MODIFY', 'REFUND'])) {
                $suspicious[] = [
                    'type' => 'Opération sensible: ' . $log->getAction(),
                    'user' => $log->getUser()?->getEmail(),
                    'timestamp' => $log->getCreatedAt(),
                    'entity' => $log->getEntity(),
                ];
            }
        }

        return array_slice($suspicious, 0, 20);
    }

    /**
     * Exporter les logs
     */
    #[Route("/export", name: "export", methods: ['GET'])]
    public function export(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $format = $request->query->get('format', 'csv');
            $logs = $this->auditLogRepository->findBy([], ['createdAt' => 'DESC'], 10000);

            if ($format === 'csv') {
                return $this->exportCsv($logs);
            } elseif ($format === 'json') {
                return $this->exportJson($logs);
            }

            throw new \Exception('Format non supporté');
        } catch (\Exception $e) {
            $this->addFlash('error', 'Erreur lors de l\'export');
            return $this->redirectToRoute('app_admin_audit_index');
        }
    }

    /**
     * Exporter en CSV
     */
    private function exportCsv(array $logs): Response
    {
        $filename = 'audit_logs_' . date('Y-m-d_H-i-s') . '.csv';

        $content = '';
        
        // En-têtes
        $content .= implode(',', [
            'Date',
            'Utilisateur',
            'Action',
            'Entité',
            'Méthode',
            'Endpoint',
            'IP',
            'Statut'
        ]) . "\n";

        // Données
        foreach ($logs as $log) {
            $content .= implode(',', [
                $log->getCreatedAt()->format('Y-m-d H:i:s'),
                $log->getUser()?->getEmail() ?? 'N/A',
                $log->getAction(),
                $log->getEntity(),
                $log->getMethod() ?? '',
                $log->getEndpoint() ?? '',
                $log->getIpAddress() ?? '',
                $log->getStatusCode() ?? '',
            ]) . "\n";
        }

        $response = new Response($content);
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', "attachment; filename=\"$filename\"");

        return $response;
    }

    /**
     * Exporter en JSON
     */
    private function exportJson(array $logs): Response
    {
        $filename = 'audit_logs_' . date('Y-m-d_H-i-s') . '.json';

        $data = array_map(fn($log) => [
            'id' => $log->getId(),
            'timestamp' => $log->getCreatedAt()->format('Y-m-d H:i:s'),
            'user' => $log->getUser()?->getEmail(),
            'action' => $log->getAction(),
            'entity' => $log->getEntity(),
            'entityId' => $log->getEntityId(),
            'method' => $log->getMethod(),
            'endpoint' => $log->getEndpoint(),
            'ipAddress' => $log->getIpAddress(),
            'statusCode' => $log->getStatusCode(),
        ], $logs);

        $response = new Response(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $response->headers->set('Content-Type', 'application/json');
        $response->headers->set('Content-Disposition', "attachment; filename=\"$filename\"");

        return $response;
    }

    /**
     * API - Statistiques des logs
     */
    #[Route("/api/stats", name: "api_stats", methods: ['GET'])]
    public function apiStats(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $logs = $this->auditLogRepository->findBy([], ['createdAt' => 'DESC'], 1000);

            $actions = [];
            $entities = [];

            foreach ($logs as $log) {
                $action = $log->getAction();
                $entity = $log->getEntity();

                $actions[$action] = ($actions[$action] ?? 0) + 1;
                $entities[$entity] = ($entities[$entity] ?? 0) + 1;
            }

            return $this->json([
                'success' => true,
                'totalLogs' => count($logs),
                'actions' => $actions,
                'entities' => $entities,
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la récupération'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}