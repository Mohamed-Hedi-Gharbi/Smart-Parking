<?php

namespace App\Controller\Security;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class LogoutController extends AbstractController
{
    /**
     * Déconnexion utilisateur
     * Cette action est gérée par Symfony Security
     * 
    */
    #[Route("/logout", name: "app_logout", methods: ['GET', 'POST'])]
    public function logout(): Response
    {
        // Cette route est gérée par Symfony Security
        // Ne devrait jamais atteindre ce point
        throw new \LogicException('This code should not be reached!');
    }

    /**
     * Confirmation de déconnexion
     * 
    */
    #[Route("/logout-confirm", name: "app_logout_confirm", methods: ['GET'])]
    public function logoutConfirm(): Response
    {
        // Vérifier si l'utilisateur est encore connecté
        if ($this->getUser()) {
            return $this->redirectToRoute('app_logout');
        }

        return $this->render('security/logout_confirm.html.twig');
    }

    /**
     * API - Déconnexion (JSON)
     * 
    */
    #[Route("/api/logout", name: "api_logout", methods: ['POST'])]
    public function apiLogout(): Response
    {
        // Cette route est gérée par Symfony Security
        // Mais on peut retourner une réponse JSON
        return $this->json([
            'success' => true,
            'message' => 'Déconnecté avec succès'
        ]);
    }
}