<?php

namespace App\Controller\Frontend;

use App\Entity\User;
use App\Service\AuthService;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Psr\Log\LoggerInterface;

#[Route('/profile', name: 'app_user_')]
class UserController extends AbstractController
{
    private AuthService $authService;
    private UserRepository $userRepository;
    private UserPasswordHasherInterface $passwordHasher;
    private LoggerInterface $logger;

    public function __construct(
        AuthService $authService,
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher,
        LoggerInterface $logger
    ) {
        $this->authService = $authService;
        $this->userRepository = $userRepository;
        $this->passwordHasher = $passwordHasher;
        $this->logger = $logger;
    }

    /**
     * Afficher le profil utilisateur
     * 
    */
    #[Route("/", name: "profile", methods: ['GET'])]
    public function profile(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        return $this->render('frontend/profile/profile.html.twig', [
            'user' => $user,
        ]);
    }

    /**
     * Modifier le profil utilisateur
     * 
    */
    #[Route("/edit", name: "edit", methods: ['GET', 'POST'])]
    public function edit(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        if ($request->isMethod('POST')) {
            return $this->handleProfileUpdate($user, $request);
        }

        return $this->render('frontend/profile/edit.html.twig', [
            'user' => $user,
        ]);
    }

    /**
     * Traiter la mise à jour du profil
     */
    private function handleProfileUpdate(User $user, Request $request): Response
    {
        $data = $request->request->all();

        $errors = [];

        if (empty($data['firstName'])) {
            $errors['firstName'] = 'Le prénom est requis';
        }

        if (empty($data['lastName'])) {
            $errors['lastName'] = 'Le nom est requis';
        }

        if (!empty($errors)) {
            return $this->render('frontend/profile/edit.html.twig', [
                'user' => $user,
                'errors' => $errors,
            ]);
        }

        try {
            $updatedUser = $this->authService->updateProfile(
                user: $user,
                firstName: $data['firstName'],
                lastName: $data['lastName'],
                phone: $data['phone'] ?? null
            );

            $this->addFlash('success', 'Profil mis à jour avec succès');
            return $this->redirectToRoute('app_user_profile');

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la mise à jour du profil', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', 'Erreur lors de la mise à jour du profil');
            return $this->redirectToRoute('app_user_edit');
        }
    }

    /**
     * Changer le mot de passe
     * 
    */
    #[Route("/change-password", name: "change_password", methods: ['GET', 'POST'])]
    public function changePassword(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        if ($request->isMethod('POST')) {
            return $this->handlePasswordChange($user, $request);
        }

        return $this->render('frontend/profile/change_password.html.twig');
    }

    /**
     * Traiter le changement de mot de passe
     */
    private function handlePasswordChange(User $user, Request $request): Response
    {
        $data = $request->request->all();

        $errors = [];

        if (empty($data['old_password'])) {
            $errors['old_password'] = 'L\'ancien mot de passe est requis';
        }

        if (empty($data['new_password'])) {
            $errors['new_password'] = 'Le nouveau mot de passe est requis';
        }

        if (empty($data['new_password_confirm'])) {
            $errors['new_password_confirm'] = 'La confirmation est requise';
        }

        if (!empty($data['new_password']) && !empty($data['new_password_confirm'])) {
            if ($data['new_password'] !== $data['new_password_confirm']) {
                $errors['new_password'] = 'Les mots de passe ne correspondent pas';
            }
        }

        if (!empty($errors)) {
            return $this->render('frontend/profile/change_password.html.twig', [
                'errors' => $errors,
            ]);
        }

        try {
            $this->authService->changePassword(
                user: $user,
                oldPassword: $data['old_password'],
                newPassword: $data['new_password']
            );

            $this->addFlash('success', 'Mot de passe changé avec succès');
            return $this->redirectToRoute('app_user_profile');

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors du changement de mot de passe', [
                'error' => $e->getMessage()
            ]);

            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('app_user_change_password');
        }
    }

    /**
     * Paramètres et notifications
     * 
    */
    #[Route("/settings", name: "settings", methods: ['GET', 'POST'])]
    public function settings(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        if ($request->isMethod('POST')) {
            $data = $request->request->all();

            // Traiter les paramètres (exemple: notifications)
            // À personnaliser selon vos besoins

            $this->addFlash('success', 'Paramètres mis à jour');
            return $this->redirectToRoute('app_user_settings');
        }

        return $this->render('frontend/profile/settings.html.twig', [
            'user' => $user,
        ]);
    }

    /**
     * Désactiver le compte
     * 
    */
    #[Route("/deactivate", name: "deactivate", methods: ['GET', 'POST'])]
    public function deactivate(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        if ($request->isMethod('POST')) {
            $confirmation = $request->request->get('confirmation');

            if ($confirmation !== 'on') {
                $this->addFlash('error', 'Vous devez confirmer la désactivation');
                return $this->redirectToRoute('app_user_deactivate');
            }

            try {
                $this->authService->deactivateAccount($user);

                $this->addFlash('success', 'Votre compte a été désactivé');
                return $this->redirectToRoute('app_logout');

            } catch (\Exception $e) {
                $this->logger->error('Erreur lors de la désactivation du compte', [
                    'error' => $e->getMessage()
                ]);

                $this->addFlash('error', 'Erreur lors de la désactivation');
                return $this->redirectToRoute('app_user_profile');
            }
        }

        return $this->render('frontend/profile/deactivate.html.twig');
    }

    /**
     * API - Données du profil
     * 
    */
    #[Route("/api", name: "api", methods: ['GET'])]
    public function api(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Not authenticated'], Response::HTTP_UNAUTHORIZED);
        }

        return $this->json([
            'success' => true,
            'user' => [
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'firstName' => $user->getFirstName(),
                'lastName' => $user->getLastName(),
                'phone' => $user->getPhone(),
                'roles' => $user->getRoles(),
                'isActive' => $user->isActive(),
                'emailVerified' => $user->isEmailVerified(),
                'createdAt' => $user->getCreatedAt()->format('Y-m-d H:i:s'),
                'lastLoginAt' => $user->getLastLoginAt()?->format('Y-m-d H:i:s'),
            ]
        ]);
    }

    /**
     * API - Mettre à jour le profil
     * 
    */
    #[Route("/api/update", name: "api_update", methods: ['POST'])]
    public function apiUpdate(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Not authenticated'], Response::HTTP_UNAUTHORIZED);
        }

        try {
            $data = json_decode($request->getContent(), true);

            if (!$data) {
                return $this->json([
                    'error' => 'Données invalides'
                ], Response::HTTP_BAD_REQUEST);
            }

            $updatedUser = $this->authService->updateProfile(
                user: $user,
                firstName: $data['firstName'] ?? $user->getFirstName(),
                lastName: $data['lastName'] ?? $user->getLastName(),
                phone: $data['phone'] ?? $user->getPhone()
            );

            return $this->json([
                'success' => true,
                'message' => 'Profil mis à jour',
                'user' => [
                    'id' => $updatedUser->getId(),
                    'email' => $updatedUser->getEmail(),
                    'firstName' => $updatedUser->getFirstName(),
                    'lastName' => $updatedUser->getLastName(),
                ]
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
    }
}