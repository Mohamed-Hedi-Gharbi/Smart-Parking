<?php

namespace App\Form;

use App\Entity\Payment;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formulaire de paiement
 * 
 * Utilisé dans PaymentController
 * Intégration avec les services de paiement (Stripe, PayPal, etc.)
 */
class PaymentFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $amount = $options['amount'] ?? 0;
        $allowedMethods = $options['allowed_methods'] ?? [
            'credit_card' => 'Carte bancaire',
            'paypal' => 'PayPal',
            'stripe' => 'Stripe',
        ];

        $builder
            // Affichage du montant (lecture seule)
            ->add('amount', MoneyType::class, [
                'label' => 'Montant à payer',
                'currency' => 'EUR',
                'data' => $amount,
                'disabled' => true,
                'attr' => [
                    'class' => 'form-control form-control-lg fw-bold',
                ],
                'help' => 'Montant total de votre réservation',
            ])
            
            // Méthode de paiement
            ->add('paymentMethod', ChoiceType::class, [
                'label' => 'Méthode de paiement',
                'choices' => $allowedMethods,
                'expanded' => true,
                'multiple' => false,
                'attr' => [
                    'class' => 'payment-method-selector',
                ],
                'label_attr' => [
                    'class' => 'form-label fw-bold',
                ],
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'Veuillez choisir une méthode de paiement'
                    ]),
                    new Assert\Choice([
                        'choices' => array_keys($allowedMethods),
                        'message' => 'Méthode de paiement invalide'
                    ])
                ],
                'required' => true,
            ]);

        // Champs pour carte bancaire
        $builder->add('cardNumber', TextType::class, [
            'label' => 'Numéro de carte',
            'mapped' => false,
            'required' => false,
            'attr' => [
                'placeholder' => '1234 5678 9012 3456',
                'class' => 'form-control',
                'autocomplete' => 'cc-number',
                'maxlength' => 19,
                'data-payment-method' => 'credit_card',
            ],
            'constraints' => [
                new Assert\Regex([
                    'pattern' => '/^[0-9\s]{13,19}$/',
                    'message' => 'Numéro de carte invalide'
                ])
            ],
        ])
        ->add('cardExpiry', TextType::class, [
            'label' => 'Date d\'expiration',
            'mapped' => false,
            'required' => false,
            'attr' => [
                'placeholder' => 'MM/AA',
                'class' => 'form-control',
                'autocomplete' => 'cc-exp',
                'maxlength' => 5,
                'data-payment-method' => 'credit_card',
            ],
            'constraints' => [
                new Assert\Regex([
                    'pattern' => '/^(0[1-9]|1[0-2])\/[0-9]{2}$/',
                    'message' => 'Format invalide (MM/AA)'
                ])
            ],
        ])
        ->add('cardCvv', TextType::class, [
            'label' => 'CVV',
            'mapped' => false,
            'required' => false,
            'attr' => [
                'placeholder' => '123',
                'class' => 'form-control',
                'autocomplete' => 'cc-csc',
                'maxlength' => 4,
                'data-payment-method' => 'credit_card',
            ],
            'constraints' => [
                new Assert\Regex([
                    'pattern' => '/^[0-9]{3,4}$/',
                    'message' => 'CVV invalide'
                ])
            ],
        ])
        ->add('cardName', TextType::class, [
            'label' => 'Nom sur la carte',
            'mapped' => false,
            'required' => false,
            'attr' => [
                'placeholder' => 'JEAN DUPONT',
                'class' => 'form-control',
                'autocomplete' => 'cc-name',
                'data-payment-method' => 'credit_card',
            ],
            'constraints' => [
                new Assert\Length([
                    'min' => 2,
                    'max' => 100,
                    'minMessage' => 'Le nom doit contenir au moins {{ limit }} caractères',
                    'maxMessage' => 'Le nom ne peut pas dépasser {{ limit }} caractères'
                ])
            ],
        ]);

        // Token pour l'intégration avec les API de paiement
        $builder->add('paymentToken', HiddenType::class, [
            'mapped' => false,
            'required' => false,
            'attr' => [
                'id' => 'payment_token',
            ],
        ]);

        // Token Stripe (si applicable)
        $builder->add('stripeToken', HiddenType::class, [
            'mapped' => false,
            'required' => false,
            'attr' => [
                'id' => 'stripe_token',
                'data-payment-method' => 'stripe',
            ],
        ]);

        // ID de commande PayPal (si applicable)
        $builder->add('paypalOrderId', HiddenType::class, [
            'mapped' => false,
            'required' => false,
            'attr' => [
                'id' => 'paypal_order_id',
                'data-payment-method' => 'paypal',
            ],
        ]);

        // Bouton de soumission
        $builder->add('submit', SubmitType::class, [
            'label' => sprintf('Payer %.2f TND', $amount),
            'attr' => [
                'class' => 'btn btn-success btn-lg w-100 fw-bold',
                'id' => 'payment-submit-btn',
            ],
        ]);

        // Événement pour validation conditionnelle selon la méthode
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) {
            $form = $event->getForm();
            $data = $form->getData();

            $paymentMethod = $form->get('paymentMethod')->getData();

            // Validation spécifique pour carte bancaire
            if ($paymentMethod === 'credit_card') {
                $requiredFields = ['cardNumber', 'cardExpiry', 'cardCvv', 'cardName'];
                
                foreach ($requiredFields as $field) {
                    $fieldData = $form->get($field)->getData();
                    if (empty($fieldData)) {
                        $form->get($field)->addError(
                            new \Symfony\Component\Form\FormError(
                                'Ce champ est requis pour le paiement par carte'
                            )
                        );
                    }
                }

                // Valider que le token de paiement est présent
                $paymentToken = $form->get('paymentToken')->getData();
                if (empty($paymentToken)) {
                    $form->addError(
                        new \Symfony\Component\Form\FormError(
                            'Erreur lors de la tokenisation du paiement. Veuillez réessayer.'
                        )
                    );
                }
            }

            // Validation pour Stripe
            if ($paymentMethod === 'stripe') {
                $stripeToken = $form->get('stripeToken')->getData();
                if (empty($stripeToken)) {
                    $form->addError(
                        new \Symfony\Component\Form\FormError(
                            'Token Stripe manquant. Veuillez réessayer.'
                        )
                    );
                }
            }

            // Validation pour PayPal
            if ($paymentMethod === 'paypal') {
                $paypalOrderId = $form->get('paypalOrderId')->getData();
                if (empty($paypalOrderId)) {
                    $form->addError(
                        new \Symfony\Component\Form\FormError(
                            'ID de commande PayPal manquant. Veuillez réessayer.'
                        )
                    );
                }
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null, // Pas directement lié à une entité
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => 'payment_form',
            'amount' => 0,
            'allowed_methods' => [
                'credit_card' => 'Carte bancaire',
                'paypal' => 'PayPal',
                'stripe' => 'Stripe',
            ],
        ]);

        $resolver->setAllowedTypes('amount', ['float', 'int', 'string']);
        $resolver->setAllowedTypes('allowed_methods', 'array');
    }

    public function getBlockPrefix(): string
    {
        return 'payment_form';
    }
}