-- Script SQL pour ajouter les champs de réinitialisation de mot de passe
-- Exécutez ce script dans votre base de données MySQL

-- Ajouter la colonne reset_token
ALTER TABLE `user` 
ADD COLUMN `reset_token` VARCHAR(100) NULL DEFAULT NULL AFTER `password`;

-- Ajouter la colonne reset_token_expires_at
ALTER TABLE `user` 
ADD COLUMN `reset_token_expires_at` DATETIME NULL DEFAULT NULL AFTER `reset_token`;

-- Ajouter un index sur reset_token pour améliorer les performances
ALTER TABLE `user` 
ADD INDEX `idx_reset_token` (`reset_token`);

-- Vérifier que les colonnes ont été ajoutées
DESCRIBE `user`;
