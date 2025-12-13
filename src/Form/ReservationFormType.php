<?php

namespace App\Form;

use App\Entity\Parking;
use App\Entity\ParkingSpace;
use App\Entity\Reservation;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formulaire de création de réservation
 * 
 * Utilisé dans ReservationController
 * Basé sur ReservationService::createReservation()
 */
class ReservationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $preselectedParking = $options['preselected_parking'] ?? null;

        $builder
            // Sélection du parking
            ->add('parking', EntityType::class, [
                'label' => 'Parking',
                'class' => Parking::class,
                'choice_label' => function (Parking $parking) {
                    return sprintf('%s - %s (%d places disponibles)', 
                        $parking->getName(),
                        $parking->getCity(),
                        $parking->getAvailableSpaces()
                    );
                },
                'query_builder' => function ($repository) {
                    return $repository->createQueryBuilder('p')
                        ->where('p.isActive = :active')
                        ->andWhere('p.availableSpaces > 0')
                        ->setParameter('active', true)
                        ->orderBy('p.city', 'ASC')
                        ->addOrderBy('p.name', 'ASC');
                },
                'placeholder' => 'Choisir un parking',
                'data' => $preselectedParking,
                'attr' => [
                    'class' => 'form-select',
                ],
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'Veuillez sélectionner un parking'
                    ])
                ],
                'required' => true,
            ])
            
            // Dates et heures
            ->add('startTime', DateTimeType::class, [
                'label' => 'Date et heure d\'arrivée',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => [
                    'class' => 'form-control',
                    'min' => (new \DateTime())->format('Y-m-d\TH:i'),
                ],
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'La date d\'arrivée est requise'
                    ]),
                    new Assert\GreaterThanOrEqual([
                        'value' => 'now',
                        'message' => 'La date d\'arrivée ne peut pas être dans le passé'
                    ])
                ],
                'required' => true,
                'help' => 'Sélectionnez la date et l\'heure d\'arrivée prévue',
            ])
            ->add('endTime', DateTimeType::class, [
                'label' => 'Date et heure de départ',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'attr' => [
                    'class' => 'form-control',
                    'min' => (new \DateTime('+1 hour'))->format('Y-m-d\TH:i'),
                ],
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'La date de départ est requise'
                    ]),
                    new Assert\GreaterThan([
                        'propertyPath' => 'parent.all[startTime].data',
                        'message' => 'La date de départ doit être après la date d\'arrivée'
                    ])
                ],
                'required' => true,
                'help' => 'Sélectionnez la date et l\'heure de départ prévue',
            ])
            
            // Informations sur le véhicule
            ->add('vehicleRegistration', TextType::class, [
                'label' => 'Immatriculation du véhicule',
                'required' => false,
                'attr' => [
                    'placeholder' => 'AB-123-CD',
                    'class' => 'form-control',
                    'maxlength' => 50,
                ],
                'constraints' => [
                    new Assert\Length([
                        'max' => 50,
                        'maxMessage' => 'L\'immatriculation ne peut pas dépasser {{ limit }} caractères'
                    ]),
                    new Assert\Regex([
                        'pattern' => '/^[A-Z0-9\-\s]+$/i',
                        'message' => 'Format d\'immatriculation invalide'
                    ])
                ],
                'help' => 'Optionnel mais recommandé pour faciliter l\'identification',
            ])
            ->add('vehicleType', ChoiceType::class, [
                'label' => 'Type de véhicule',
                'required' => false,
                'placeholder' => 'Sélectionner un type',
                'choices' => [
                    'Voiture' => 'car',
                    'Moto' => 'motorcycle',
                    'Camionnette' => 'van',
                    'SUV' => 'suv',
                    'Véhicule électrique' => 'electric',
                    'Utilitaire' => 'utility',
                    'Autre' => 'other',
                ],
                'attr' => [
                    'class' => 'form-select',
                ],
            ])
            
            // Notes additionnelles
            ->add('notes', TextareaType::class, [
                'label' => 'Notes / Demandes spéciales',
                'required' => false,
                'attr' => [
                    'placeholder' => 'Informations supplémentaires, demandes particulières...',
                    'class' => 'form-control',
                    'rows' => 3,
                    'maxlength' => 500,
                ],
                'constraints' => [
                    new Assert\Length([
                        'max' => 500,
                        'maxMessage' => 'Les notes ne peuvent pas dépasser {{ limit }} caractères'
                    ])
                ],
                'help' => 'Maximum 500 caractères',
            ])
            
            ->add('submit', SubmitType::class, [
                'label' => 'Réserver maintenant',
                'attr' => [
                    'class' => 'btn btn-primary btn-lg w-100',
                ],
            ]);

        // Événement pour calculer dynamiquement le prix estimé
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) {
            $form = $event->getForm();
            $data = $event->getData();

            // Ajouter un champ en lecture seule pour afficher le prix estimé
            if ($data instanceof Reservation && $data->getTotalPrice()) {
                $form->add('estimatedPrice', TextType::class, [
                    'label' => 'Prix estimé',
                    'mapped' => false,
                    'data' => $data->getTotalPrice() . ' TND',
                    'disabled' => true,
                    'attr' => [
                        'class' => 'form-control',
                    ],
                ]);
            }
        });

        // Valider dynamiquement la durée maximale (30 jours)
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) {
            $form = $event->getForm();
            $data = $form->getData();

            if ($data instanceof Reservation) {
                $startTime = $data->getStartTime();
                $endTime = $data->getEndTime();

                if ($startTime && $endTime) {
                    $duration = $endTime->getTimestamp() - $startTime->getTimestamp();
                    $maxDuration = 30 * 24 * 3600; // 30 jours

                    if ($duration > $maxDuration) {
                        $form->get('endTime')->addError(
                            new \Symfony\Component\Form\FormError(
                                'La durée de réservation ne peut pas dépasser 30 jours'
                            )
                        );
                    }

                    if ($duration < 3600) { // Minimum 1 heure
                        $form->get('endTime')->addError(
                            new \Symfony\Component\Form\FormError(
                                'La durée minimale de réservation est d\'1 heure'
                            )
                        );
                    }
                }
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Reservation::class,
            'csrf_protection' => true,
            'preselected_parking' => null,
        ]);

        $resolver->setAllowedTypes('preselected_parking', ['null', Parking::class]);
    }

    public function getBlockPrefix(): string
    {
        return 'reservation_form';
    }
}