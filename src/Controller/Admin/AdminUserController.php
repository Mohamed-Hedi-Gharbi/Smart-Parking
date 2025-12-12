<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface;

#[Route('/admin/users', name: 'app_admin_user_')]
class AdminUserController extends AbstractController
{
    private UserRepository $userRepository;
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;

    public function __construct(
        UserRepository $userRepository,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger
    ) {
        $this->userRepository = $userRepository;
        $this->entityManager = $entityManager;
        $this->logger = $logger;
    }

    /**
     * Liste des utilisateurs
     */
    #[Route("/", name: "index", methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $page = $request->query->getInt('page', 1);
        $limit = 20;
        $search = $request->query->get('search', '');

        try {
            $allUsers = $this->userRepository->findAll();
            
            // Filtrer par recherche si nécessaire
            if ($search) {
                $allUsers = array_filter($allUsers, function($user) use ($search) {
                    $searchLower = strtolower($search);
                    return strpos(strtolower($user->getEmail()), $searchLower) !== false
                        || strpos(strtolower($user->getFirstName()), $searchLower) !== false
                        || strpos(strtolower($user->getLastName()), $searchLower) !== false;
                });
            }

            $total = count($allUsers);
            $pages = ceil($total / $limit);
            $offset = ($page - 1) * $limit;
            $users = array_slice($allUsers, $offset, $limit);

            return $this->render('admin/user/index.html.twig', [
                'users' => $users,
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => $pages,
                'search' => $search,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des utilisateurs', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors du chargement des utilisateurs');
            return $this->redirectToRoute('app_admin_dashboard');
        }
    }

    /**
     * Voir les détails d'un utilisateur
     */
    #[Route("/{id}", name: "show", methods: ['GET'], priority: -1)]
    public function show(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $user = $this->userRepository->find($id);

            if (!$user) {
                throw $this->createNotFoundException('Utilisateur non trouvé');
            }

            return $this->render('admin/user/show.html.twig', [
                'user' => $user,
            ]);
        } catch (\Exception $e) {
            $this->addFlash('error', 'Utilisateur non trouvé');
            return $this->redirectToRoute('app_admin_user_index');
        }
    }

    /**
     * Éditer un utilisateur
     */
    #[Route("/{id}/edit", name: "edit", methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $user = $this->userRepository->find($id);

            if (!$user) {
                throw $this->createNotFoundException('Utilisateur non trouvé');
            }

            if ($request->isMethod('POST')) {
                return $this->handleUserUpdate($user, $request);
            }

            return $this->render('admin/user/edit.html.twig', [
                'user' => $user,
            ]);
        } catch (\Exception $e) {
            $this->addFlash('error', 'Erreur lors du chargement de l\'utilisateur');
            return $this->redirectToRoute('app_admin_user_index');
        }
    }

    /**
     * Traiter la mise à jour d'un utilisateur
     */
    private function handleUserUpdate(User $user, Request $request): Response
    {
        $data = $request->request->all();

        try {
            if (!empty($data['firstName'])) {
                $user->setFirstName($data['firstName']);
            }
            if (!empty($data['lastName'])) {
                $user->setLastName($data['lastName']);
            }
            if (isset($data['phone'])) {
                $user->setPhone($data['phone']);
            }
            
            $user->setIsActive(isset($data['isActive']) && $data['isActive'] === 'on');

            // Gérer les rôles
            if (isset($data['roles']) && is_array($data['roles'])) {
                $user->setRoles($data['roles']);
            }

            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->logger->info('Utilisateur mis à jour', [
                'userId' => $user->getId(),
                'email' => $user->getEmail()
            ]);

            $this->addFlash('success', 'Utilisateur mis à jour avec succès');
            return $this->redirectToRoute('app_admin_user_show', ['id' => $user->getId()]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la mise à jour', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors de la mise à jour');
            return $this->redirectToRoute('app_admin_user_edit', ['id' => $user->getId()]);
        }
    }

    /**
     * Désactiver un utilisateur
     */
    #[Route("/{id}/deactivate", name: "deactivate", methods: ['POST'])]
    public function deactivate(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $user = $this->userRepository->find($id);

            if (!$user) {
                throw $this->createNotFoundException('Utilisateur non trouvé');
            }

            // Éviter l'auto-désactivation
            $currentUser = $this->getUser();
            if ($currentUser instanceof User && $user->getId() === $currentUser->getId()) {
                $this->addFlash('error', 'Vous ne pouvez pas désactiver votre propre compte');
                return $this->redirectToRoute('app_admin_user_show', ['id' => $user->getId()]);
            }

            $user->setIsActive(false);
            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->logger->info('Utilisateur désactivé', [
                'userId' => $user->getId()
            ]);

            $this->addFlash('success', 'Utilisateur désactivé');
            return $this->redirectToRoute('app_admin_user_show', ['id' => $user->getId()]);

        } catch (\Exception $e) {
            $this->addFlash('error', 'Erreur lors de la désactivation');
            return $this->redirectToRoute('app_admin_user_index');
        }
    }

    /**
     * Activer un utilisateur
     */
    #[Route("/{id}/activate", name: "activate", methods: ['POST'])]
    public function activate(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $user = $this->userRepository->find($id);

            if (!$user) {
                throw $this->createNotFoundException('Utilisateur non trouvé');
            }

            $user->setIsActive(true);
            $this->entityManager->persist($user);
            $this->entityManager->flush();

            $this->logger->info('Utilisateur activé', [
                'userId' => $user->getId()
            ]);

            $this->addFlash('success', 'Utilisateur activé');
            return $this->redirectToRoute('app_admin_user_show', ['id' => $user->getId()]);

        } catch (\Exception $e) {
            $this->addFlash('error', 'Erreur lors de l\'activation');
            return $this->redirectToRoute('app_admin_user_index');
        }
    }

    /**
     * Supprimer un utilisateur
     */
    #[Route("/{id}/delete", name: "delete", methods: ['POST'])]
    public function delete(string $id): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        try {
            $user = $this->userRepository->find($id);

            if (!$user) {
                throw $this->createNotFoundException('Utilisateur non trouvé');
            }

            // Éviter l'auto-suppression
            $currentUser = $this->getUser();
            if ($currentUser instanceof User && $user->getId() === $currentUser->getId()) {
                $this->addFlash('error', 'Vous ne pouvez pas supprimer votre propre compte');
                return $this->redirectToRoute('app_admin_user_show', ['id' => $user->getId()]);
            }

            $this->entityManager->remove($user);
            $this->entityManager->flush();

            $this->logger->info('Utilisateur supprimé', [
                'userId' => $id
            ]);

            $this->addFlash('success', 'Utilisateur supprimé');
            return $this->redirectToRoute('app_admin_user_index');

        } catch (\Exception $e) {
            $this->addFlash('error', 'Erreur lors de la suppression');
            return $this->redirectToRoute('app_admin_user_index');
        }
    }

    /**
     * API - Liste des utilisateurs
     */
    #[Route("/api/list", name: "api_list", methods: ['GET'], priority: 1)]
    public function apiList(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 20);
        $search = $request->query->get('search', '');

        try {
            $allUsers = $this->userRepository->findAll();
            
            if ($search) {
                $allUsers = array_filter($allUsers, function($user) use ($search) {
                    $searchLower = strtolower($search);
                    return strpos(strtolower($user->getEmail()), $searchLower) !== false
                        || strpos(strtolower($user->getFirstName()), $searchLower) !== false
                        || strpos(strtolower($user->getLastName()), $searchLower) !== false;
                });
            }

            $offset = ($page - 1) * $limit;
            $users = array_slice($allUsers, $offset, $limit);

            return $this->json([
                'success' => true,
                'page' => $page,
                'limit' => $limit,
                'data' => array_map(fn($u) => [
                    'id' => $u->getId(),
                    'email' => $u->getEmail(),
                    'firstName' => $u->getFirstName(),
                    'lastName' => $u->getLastName(),
                    'isActive' => $u->isActive(),
                    'roles' => $u->getRoles(),
                    'createdAt' => $u->getCreatedAt()->format('Y-m-d H:i:s'),
                ], $users)
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la récupération'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}