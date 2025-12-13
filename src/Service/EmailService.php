<?php

namespace App\Service;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Psr\Log\LoggerInterface;

class EmailService
{
    private MailerInterface $mailer;
    private LoggerInterface $logger;
    private string $fromAddress;
    private string $fromName;
    private string $appUrl;

    public function __construct(
        MailerInterface $mailer,
        LoggerInterface $logger,
        string $fromAddress = 'noreply@smartparking.tn',
        string $fromName = 'Smart Parking',
        string $appUrl = 'http://127.0.0.1:8000'
    ) {
        $this->mailer = $mailer;
        $this->logger = $logger;
        $this->fromAddress = $fromAddress;
        $this->fromName = $fromName;
        $this->appUrl = $appUrl;
    }

    /**
     * Envoie un email de réinitialisation de mot de passe
     */
    public function sendPasswordResetEmail(string $toEmail, string $toName, string $resetToken): bool
    {
        try {
            // Construire l'URL de réinitialisation
            $resetUrl = $this->appUrl . '/reset-password/' . $resetToken;

            // Créer l'email
            $email = (new TemplatedEmail())
                ->from(new Address($this->fromAddress, $this->fromName))
                ->to(new Address($toEmail, $toName))
                ->subject('Réinitialisation de votre mot de passe - Smart Parking')
                ->htmlTemplate('email/password_reset.html.twig')
                ->context([
                    'resetUrl' => $resetUrl,
                    'userName' => $toName,
                    'expirationTime' => '1 heure',
                ]);

            // Envoyer l'email
            $this->mailer->send($email);

            $this->logger->info('Email de réinitialisation envoyé', [
                'to' => $toEmail,
                'token' => substr($resetToken, 0, 10) . '...',
            ]);

            return true;

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de l\'envoi de l\'email de réinitialisation', [
                'error' => $e->getMessage(),
                'to' => $toEmail,
            ]);

            return false;
        }
    }

    /**
     * Envoie un email de bienvenue
     */
    public function sendWelcomeEmail(string $toEmail, string $toName): bool
    {
        try {
            $email = (new TemplatedEmail())
                ->from(new Address($this->fromAddress, $this->fromName))
                ->to(new Address($toEmail, $toName))
                ->subject('Bienvenue sur Smart Parking !')
                ->htmlTemplate('email/welcome.html.twig')
                ->context([
                    'userName' => $toName,
                ]);

            $this->mailer->send($email);

            $this->logger->info('Email de bienvenue envoyé', ['to' => $toEmail]);

            return true;

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de l\'envoi de l\'email de bienvenue', [
                'error' => $e->getMessage(),
                'to' => $toEmail,
            ]);

            return false;
        }
    }

    /**
     * Envoie un email de confirmation de réservation
     */
    public function sendReservationConfirmation(string $toEmail, string $toName, array $reservationData): bool
    {
        try {
            $email = (new TemplatedEmail())
                ->from(new Address($this->fromAddress, $this->fromName))
                ->to(new Address($toEmail, $toName))
                ->subject('Confirmation de votre réservation - Smart Parking')
                ->htmlTemplate('email/reservation_confirmation.html.twig')
                ->context([
                    'userName' => $toName,
                    'reservation' => $reservationData,
                ]);

            $this->mailer->send($email);

            $this->logger->info('Email de confirmation de réservation envoyé', ['to' => $toEmail]);

            return true;

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de l\'envoi de l\'email de confirmation', [
                'error' => $e->getMessage(),
                'to' => $toEmail,
            ]);

            return false;
        }
    }
}
