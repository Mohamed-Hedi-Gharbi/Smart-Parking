<?php

namespace App\Service;

use App\Entity\AuditLog;
use App\Entity\User;
use App\Repository\AuditLogRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Exception;

/**
 * Service d'audit pour enregistrer les actions des utilisateurs
 * 
 * Responsabilités:
 * - Enregistrer les actions (CREATE, UPDATE, DELETE, LOGIN)
 * - Tracker les changements de données
 * - Conserver l'IP et l'user agent
 * - Générer des rapports d'audit
 */
class AuditService
{
    private AuditLogRepository $auditLogRepository;
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;
    private RequestStack $requestStack;

    public function __construct(
        AuditLogRepository $auditLogRepository,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger,
        RequestStack $requestStack
    ) {
        $this->auditLogRepository = $auditLogRepository;
        $this->entityManager = $entityManager;
        $this->logger = $logger;
        $this->requestStack = $requestStack;
    }

    /**
     * Enregistrer une action d'utilisateur
     */
    public function logAction(
        ?User $user,
        string $action,
        string $entity,
        ?string $entityId = null,
        ?array $newValues = null,
        ?array $oldValues = null,
        ?string $description = null
    ): void {
        try {
            $request = $this->requestStack->getCurrentRequest();

            $auditLog = new AuditLog();
            $auditLog->setUser($user);
            $auditLog->setAction($action);
            $auditLog->setEntity($entity);
            $auditLog->setEntityId($entityId);
            $auditLog->setNewValue($newValues);
            $auditLog->setOldValue($oldValues);
            $auditLog->setDescription($description);

            // Capturer les informations de la requête
            if ($request) {
                $auditLog->setIpAddress($this->getClientIp($request));
                $auditLog->setUserAgent($request->headers->get('User-Agent'));
                $auditLog->setMethod($request->getMethod());
                $auditLog->setEndpoint($request->getPathInfo());
            }

            // Enregistrer le code HTTP si disponible
            if ($request && $request->attributes->has('statusCode')) {
                $auditLog->setStatusCode($request->attributes->get('statusCode'));
            }

            $this->entityManager->persist($auditLog);
            $this->entityManager->flush();

            $this->logger->info('Action auditée', [
                'action' => $action,
                'entity' => $entity,
                'userId' => $user?->getId(),
            ]);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de l\'enregistrement d\'audit', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Enregistrer une connexion utilisateur
     */
    public function logLogin(User $user): void
    {
        $this->logAction(
            $user,
            'LOGIN',
            'User',
            $user->getId(),
            null,
            null,
            "L'utilisateur {$user->getEmail()} s'est connecté"
        );
    }

    /**
     * Enregistrer une déconnexion utilisateur
     */
    public function logLogout(User $user): void
    {
        $this->logAction(
            $user,
            'LOGOUT',
            'User',
            $user->getId(),
            null,
            null,
            "L'utilisateur {$user->getEmail()} s'est déconnecté"
        );
    }

    /**
     * Enregistrer une tentative de connexion échouée
     */
    public function logFailedLogin(string $email): void
    {
        try {
            $request = $this->requestStack->getCurrentRequest();
            $ipAddress = $request ? $this->getClientIp($request) : null;

            $auditLog = new AuditLog();
            $auditLog->setAction('FAILED_LOGIN');
            $auditLog->setEntity('User');
            $auditLog->setIpAddress($ipAddress);
            $auditLog->setDescription("Tentative de connexion échouée pour: $email");

            if ($request) {
                $auditLog->setUserAgent($request->headers->get('User-Agent'));
                $auditLog->setMethod($request->getMethod());
                $auditLog->setEndpoint($request->getPathInfo());
            }

            $this->entityManager->persist($auditLog);
            $this->entityManager->flush();

            $this->logger->warning('Tentative de connexion échouée', ['email' => $email]);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors du logging de connexion échouée', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Enregistrer une création d'utilisateur
     */
    public function logUserCreation(User $user, ?User $createdBy = null): void
    {
        $this->logAction(
            $createdBy,
            'USER_CREATED',
            'User',
            $user->getId(),
            [
                'email' => $user->getEmail(),
                'firstName' => $user->getFirstName(),
                'lastName' => $user->getLastName(),
                'roles' => $user->getRoles(),
            ],
            null,
            "Nouvel utilisateur créé: {$user->getEmail()}"
        );
    }

    /**
     * Enregistrer une mise à jour d'utilisateur
     */
    public function logUserUpdate(User $user, array $oldValues, array $newValues, ?User $updatedBy = null): void
    {
        $this->logAction(
            $updatedBy ?? $user,
            'USER_UPDATED',
            'User',
            $user->getId(),
            $newValues,
            $oldValues,
            "Profil utilisateur mis à jour: {$user->getEmail()}"
        );
    }

    /**
     * Enregistrer une suppression d'utilisateur
     */
    public function logUserDeletion(User $user, ?User $deletedBy = null): void
    {
        $this->logAction(
            $deletedBy,
            'USER_DELETED',
            'User',
            $user->getId(),
            null,
            [
                'email' => $user->getEmail(),
                'firstName' => $user->getFirstName(),
                'lastName' => $user->getLastName(),
            ],
            "Utilisateur supprimé: {$user->getEmail()}"
        );
    }

    /**
     * Enregistrer un changement de mot de passe
     */
    public function logPasswordChange(User $user): void
    {
        $this->logAction(
            $user,
            'PASSWORD_CHANGED',
            'User',
            $user->getId(),
            null,
            null,
            "Mot de passe changé pour: {$user->getEmail()}"
        );
    }

    /**
     * Enregistrer une création de réservation
     */
    public function logReservationCreation(User $user, string $reservationId, array $details): void
    {
        $this->logAction(
            $user,
            'RESERVATION_CREATED',
            'Reservation',
            $reservationId,
            $details,
            null,
            "Réservation créée par {$user->getEmail()}"
        );
    }

    /**
     * Enregistrer une annulation de réservation
     */
    public function logReservationCancellation(User $user, string $reservationId, string $reason): void
    {
        $this->logAction(
            $user,
            'RESERVATION_CANCELLED',
            'Reservation',
            $reservationId,
            ['cancelled' => true, 'reason' => $reason],
            null,
            "Réservation annulée: $reason"
        );
    }

    /**
     * Enregistrer un paiement
     */
    public function logPayment(User $user, string $paymentId, array $details): void
    {
        $this->logAction(
            $user,
            'PAYMENT_PROCESSED',
            'Payment',
            $paymentId,
            $details,
            null,
            "Paiement traité: {$details['amount']}TND"
        );
    }

    /**
     * Obtenir l'historique d'audit d'un utilisateur
     */
    public function getUserAuditHistory(User $user, int $limit = 50): array
    {
        try {
            $logs = $this->auditLogRepository->findByUser($user);
            return array_slice($logs, 0, $limit);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la récupération de l\'historique utilisateur', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Obtenir l'historique d'audit par action
     */
    public function getAuditHistoryByAction(string $action, int $limit = 50): array
    {
        try {
            $logs = $this->auditLogRepository->findByAction($action);
            return array_slice($logs, 0, $limit);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la récupération de l\'historique par action', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Obtenir l'historique d'audit par entité
     */
    public function getAuditHistoryByEntity(string $entity, int $limit = 50): array
    {
        try {
            $logs = $this->auditLogRepository->findByEntity($entity);
            return array_slice($logs, 0, $limit);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la récupération de l\'historique par entité', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Obtenir les logs récents
     */
    public function getRecentLogs(int $limit = 100): array
    {
        try {
            return $this->auditLogRepository->findRecent($limit);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la récupération des logs récents', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Obtenir l'historique d'audit sur une période
     */
    public function getAuditHistoryByDateRange(\DateTime $startDate, \DateTime $endDate): array
    {
        try {
            return $this->auditLogRepository->findByDateRange($startDate, $endDate);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la récupération de l\'historique par date', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Compter les actions par type
     */
    public function countActionsByType(string $action): int
    {
        try {
            return $this->auditLogRepository->countByAction($action);
        } catch (Exception $e) {
            $this->logger->error('Erreur lors du comptage des actions', [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }

    /**
     * Générer un rapport d'audit complet
     */
    public function generateAuditReport(\DateTime $startDate, \DateTime $endDate): array
    {
        try {
            $logs = $this->getAuditHistoryByDateRange($startDate, $endDate);

            $report = [
                'period' => [
                    'start' => $startDate->format('Y-m-d H:i:s'),
                    'end' => $endDate->format('Y-m-d H:i:s'),
                ],
                'totalActions' => count($logs),
                'actionsByType' => [],
                'actionsByEntity' => [],
                'actionsByUser' => [],
                'suspiciousActivities' => [],
            ];

            // Compiler les statistiques
            foreach ($logs as $log) {
                // Par type
                $action = $log->getAction();
                $report['actionsByType'][$action] = ($report['actionsByType'][$action] ?? 0) + 1;

                // Par entité
                $entity = $log->getEntity();
                $report['actionsByEntity'][$entity] = ($report['actionsByEntity'][$entity] ?? 0) + 1;

                // Par utilisateur
                if ($log->getUser()) {
                    $userId = $log->getUser()->getId();
                    if (!isset($report['actionsByUser'][$userId])) {
                        $report['actionsByUser'][$userId] = [
                            'user' => $log->getUser()->getEmail(),
                            'count' => 0,
                        ];
                    }
                    $report['actionsByUser'][$userId]['count']++;
                }

                // Détecter les activités suspectes
                $report['suspiciousActivities'] = array_merge(
                    $report['suspiciousActivities'],
                    $this->detectSuspiciousActivity($log)
                );
            }

            return $report;
        } catch (Exception $e) {
            $this->logger->error('Erreur lors de la génération du rapport d\'audit', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Détecter les activités suspectes
     */
    private function detectSuspiciousActivity(AuditLog $log): array
    {
        $suspicious = [];

        // Tentatives de connexion échouées multiples depuis la même IP
        if ($log->getAction() === 'FAILED_LOGIN') {
            $suspicious[] = [
                'type' => 'multiple_failed_logins',
                'ip' => $log->getIpAddress(),
                'timestamp' => $log->getCreatedAt(),
                'severity' => 'medium',
            ];
        }

        // Actions sensibles sur les données utilisateur
        if (in_array($log->getAction(), ['USER_DELETED', 'PASSWORD_CHANGED'])) {
            $suspicious[] = [
                'type' => 'sensitive_action',
                'action' => $log->getAction(),
                'user' => $log->getUser()?->getEmail(),
                'timestamp' => $log->getCreatedAt(),
                'severity' => 'high',
            ];
        }

        // Modifications de données importantes
        if ($log->getAction() === 'USER_UPDATED' && $log->getOldValue()) {
            $suspicious[] = [
                'type' => 'data_modification',
                'entity' => $log->getEntity(),
                'timestamp' => $log->getCreatedAt(),
                'severity' => 'low',
            ];
        }

        return $suspicious;
    }

    /**
     * Obtenir l'IP du client
     */
    private function getClientIp($request): ?string
    {
        if ($request->headers->has('X-Forwarded-For')) {
            $ips = explode(',', $request->headers->get('X-Forwarded-For'));
            return trim($ips[0]);
        }

        return $request->getClientIp();
    }
}