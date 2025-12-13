<?php

namespace App\Form;

use App\Entity\Parking;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formulaire de création/édition de parking
 * 
 * Utilisé dans AdminParkingController pour gérer les parkings
 * Basé sur l'entité Parking
 */
class ParkingFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isAdmin = $options['is_admin'] ?? true;
        $isEdit = $options['is_edit'] ?? false;

        $builder
            // Informations de base
            ->add('name', TextType::class, [
                'label' => 'Nom du parking',
                'attr' => [
                    'placeholder' => 'Ex: Parking Centre-Ville',
                    'class' => 'form-control',
                ],
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'Le nom du parking est requis'
                    ]),
                    new Assert\Length([
                        'min' => 3,
                        'max' => 255,
                        'minMessage' => 'Le nom doit contenir au moins {{ limit }} caractères',
                        'maxMessage' => 'Le nom ne peut pas dépasser {{ limit }} caractères'
                    ])
                ],
                'required' => true,
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => [
                    'placeholder' => 'Description détaillée du parking...',
                    'class' => 'form-control',
                    'rows' => 4,
                ],
                'constraints' => [
                    new Assert\Length([
                        'max' => 1000,
                        'maxMessage' => 'La description ne peut pas dépasser {{ limit }} caractères'
                    ])
                ],
            ])
            
            // Localisation
            ->add('address', TextType::class, [
                'label' => 'Adresse',
                'attr' => [
                    'placeholder' => '123 Rue de la République',
                    'class' => 'form-control',
                ],
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'L\'adresse est requise'
                    ]),
                    new Assert\Length([
                        'max' => 255,
                        'maxMessage' => 'L\'adresse ne peut pas dépasser {{ limit }} caractères'
                    ])
                ],
                'required' => true,
            ])
            ->add('city', TextType::class, [
                'label' => 'Ville',
                'attr' => [
                    'placeholder' => 'Ariana',
                    'class' => 'form-control',
                ],
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'La ville est requise'
                    ]),
                    new Assert\Length([
                        'max' => 100,
                        'maxMessage' => 'La ville ne peut pas dépasser {{ limit }} caractères'
                    ])
                ],
                'required' => true,
            ])
            ->add('postalCode', TextType::class, [
                'label' => 'Code postal',
                'attr' => [
                    'placeholder' => '75000',
                    'class' => 'form-control',
                ],
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'Le code postal est requis'
                    ]),
                    new Assert\Regex([
                        'pattern' => '/^[0-9]{4,10}$/',
                        'message' => 'Code postal invalide'
                    ])
                ],
                'required' => true,
            ])
            ->add('latitude', NumberType::class, [
                'label' => 'Latitude',
                'scale' => 8,
                'attr' => [
                    'placeholder' => '48.8566',
                    'class' => 'form-control',
                    'step' => '0.00000001',
                ],
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'La latitude est requise'
                    ]),
                    new Assert\Range([
                        'min' => -90,
                        'max' => 90,
                        'notInRangeMessage' => 'La latitude doit être entre {{ min }} et {{ max }}'
                    ])
                ],
                'required' => true,
            ])
            ->add('longitude', NumberType::class, [
                'label' => 'Longitude',
                'scale' => 8,
                'attr' => [
                    'placeholder' => '2.3522',
                    'class' => 'form-control',
                    'step' => '0.00000001',
                ],
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'La longitude est requise'
                    ]),
                    new Assert\Range([
                        'min' => -180,
                        'max' => 180,
                        'notInRangeMessage' => 'La longitude doit être entre {{ min }} et {{ max }}'
                    ])
                ],
                'required' => true,
            ])
            
            // Capacité
            ->add('totalSpaces', IntegerType::class, [
                'label' => 'Nombre total de places',
                'attr' => [
                    'placeholder' => '100',
                    'class' => 'form-control',
                    'min' => 1,
                ],
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'Le nombre de places est requis'
                    ]),
                    new Assert\Positive([
                        'message' => 'Le nombre de places doit être positif'
                    ]),
                    new Assert\Range([
                        'min' => 1,
                        'max' => 10000,
                        'notInRangeMessage' => 'Le nombre de places doit être entre {{ min }} et {{ max }}'
                    ])
                ],
                'required' => true,
                'disabled' => $isEdit, // Ne pas modifier en édition
            ])
            
            // Horaires
            ->add('openingTime', TimeType::class, [
                'label' => 'Heure d\'ouverture',
                'input' => 'datetime',
                'widget' => 'single_text',
                'attr' => [
                    'class' => 'form-control',
                ],
                'required' => true,
            ])
            ->add('closingTime', TimeType::class, [
                'label' => 'Heure de fermeture',
                'input' => 'datetime',
                'widget' => 'single_text',
                'attr' => [
                    'class' => 'form-control',
                ],
                'required' => true,
            ])
            
            // Tarifs
            ->add('hourlyRate', MoneyType::class, [
                'label' => 'Tarif horaire (TND)',
                'currency' => 'EUR',
                'attr' => [
                    'placeholder' => '2.50',
                    'class' => 'form-control',
                    'step' => '0.01',
                ],
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'Le tarif horaire est requis'
                    ]),
                    new Assert\Positive([
                        'message' => 'Le tarif doit être positif'
                    ]),
                    new Assert\Range([
                        'min' => 0.10,
                        'max' => 100,
                        'notInRangeMessage' => 'Le tarif horaire doit être entre {{ min }}TND et {{ max }}TND'
                    ])
                ],
                'required' => true,
            ])
            ->add('dailyRate', MoneyType::class, [
                'label' => 'Tarif journalier (TND)',
                'currency' => 'EUR',
                'required' => false,
                'attr' => [
                    'placeholder' => '15.00',
                    'class' => 'form-control',
                    'step' => '0.01',
                ],
                'constraints' => [
                    new Assert\Positive([
                        'message' => 'Le tarif doit être positif'
                    ]),
                    new Assert\Range([
                        'min' => 0,
                        'max' => 1000,
                        'notInRangeMessage' => 'Le tarif journalier doit être entre {{ min }}TND et {{ max }}TND'
                    ])
                ],
            ])
            ->add('monthlyRate', MoneyType::class, [
                'label' => 'Tarif mensuel (TND)',
                'currency' => 'EUR',
                'required' => false,
                'attr' => [
                    'placeholder' => '120.00',
                    'class' => 'form-control',
                    'step' => '0.01',
                ],
                'constraints' => [
                    new Assert\Positive([
                        'message' => 'Le tarif doit être positif'
                    ]),
                    new Assert\Range([
                        'min' => 0,
                        'max' => 10000,
                        'notInRangeMessage' => 'Le tarif mensuel doit être entre {{ min }}TND et {{ max }}TND'
                    ])
                ],
            ])
            
            // Équipements
            ->add('hasCamera', CheckboxType::class, [
                'label' => 'Vidéosurveillance',
                'required' => false,
                'attr' => [
                    'class' => 'form-check-input',
                ],
                'label_attr' => [
                    'class' => 'form-check-label',
                ],
            ])
            ->add('hasLighting', CheckboxType::class, [
                'label' => 'Éclairage',
                'required' => false,
                'attr' => [
                    'class' => 'form-check-input',
                ],
                'label_attr' => [
                    'class' => 'form-check-label',
                ],
            ])
            ->add('hasEVCharging', CheckboxType::class, [
                'label' => 'Bornes de recharge électrique',
                'required' => false,
                'attr' => [
                    'class' => 'form-check-input',
                ],
                'label_attr' => [
                    'class' => 'form-check-label',
                ],
            ])
            
            // Statut
            ->add('isActive', CheckboxType::class, [
                'label' => 'Parking actif',
                'required' => false,
                'attr' => [
                    'class' => 'form-check-input',
                ],
                'label_attr' => [
                    'class' => 'form-check-label',
                ],
            ]);

        // Propriétaire (uniquement pour les admins en création)
        if ($isAdmin && !$isEdit) {
            $builder->add('owner', EntityType::class, [
                'label' => 'Propriétaire',
                'class' => User::class,
                'choice_label' => function (User $user) {
                    return sprintf('%s %s (%s)', 
                        $user->getFirstName(), 
                        $user->getLastName(), 
                        $user->getEmail()
                    );
                },
                'placeholder' => 'Sélectionner un propriétaire',
                'attr' => [
                    'class' => 'form-select',
                ],
                'constraints' => [
                    new Assert\NotBlank([
                        'message' => 'Le propriétaire est requis'
                    ])
                ],
                'required' => true,
            ]);
        }

        $builder->add('submit', SubmitType::class, [
            'label' => $isEdit ? 'Mettre à jour' : 'Créer le parking',
            'attr' => [
                'class' => 'btn btn-primary',
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Parking::class,
            'csrf_protection' => true,
            'is_admin' => true,
            'is_edit' => false,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'parking_form';
    }
}