<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251113195322 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE audit_logs (id VARCHAR(36) NOT NULL, user_id VARCHAR(36) DEFAULT NULL, action VARCHAR(100) NOT NULL, entity VARCHAR(100) NOT NULL, entity_id VARCHAR(36) DEFAULT NULL, old_value JSON DEFAULT NULL, new_value JSON DEFAULT NULL, ip_address VARCHAR(45) DEFAULT NULL, user_agent VARCHAR(500) DEFAULT NULL, method VARCHAR(20) DEFAULT NULL, endpoint VARCHAR(500) DEFAULT NULL, status_code INT DEFAULT NULL, description LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_D62F2858A76ED395 (user_id), INDEX IDX_D62F285847CC8C92 (action), INDEX IDX_D62F28588B8E8428 (created_at), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE notifications (id VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, type VARCHAR(100) NOT NULL, title VARCHAR(255) NOT NULL, message LONGTEXT NOT NULL, data JSON DEFAULT NULL, is_read TINYINT(1) NOT NULL, read_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', is_sent TINYINT(1) NOT NULL, send_channel VARCHAR(50) DEFAULT NULL, sent_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', is_deleted TINYINT(1) NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', expires_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_6000B0D3A76ED395 (user_id), INDEX IDX_6000B0D3DA46F46 (is_read), INDEX IDX_6000B0D38B8E8428 (created_at), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE parking_spaces (id VARCHAR(36) NOT NULL, parking_id VARCHAR(36) NOT NULL, space_number VARCHAR(50) NOT NULL, floor VARCHAR(50) NOT NULL, section VARCHAR(50) DEFAULT NULL, status VARCHAR(50) NOT NULL, type VARCHAR(50) DEFAULT NULL, is_handicap_accessible TINYINT(1) NOT NULL, is_evcharging TINYINT(1) NOT NULL, latitude NUMERIC(10, 8) DEFAULT NULL, longitude NUMERIC(10, 8) DEFAULT NULL, last_updated_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_893C47E5F17B2DD (parking_id), INDEX IDX_893C47E5E72C9CC1 (space_number), INDEX IDX_893C47E57B00651C (status), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE parkings (id VARCHAR(36) NOT NULL, owner_id VARCHAR(36) NOT NULL, name VARCHAR(255) NOT NULL, description LONGTEXT DEFAULT NULL, address VARCHAR(255) NOT NULL, city VARCHAR(100) NOT NULL, postal_code VARCHAR(10) NOT NULL, latitude NUMERIC(10, 8) NOT NULL, longitude NUMERIC(10, 8) NOT NULL, total_spaces INT NOT NULL, available_spaces INT NOT NULL, opening_time TIME NOT NULL, closing_time TIME NOT NULL, hourly_rate NUMERIC(10, 2) NOT NULL, daily_rate NUMERIC(10, 2) DEFAULT NULL, monthly_rate NUMERIC(10, 2) DEFAULT NULL, status VARCHAR(50) NOT NULL, is_active TINYINT(1) NOT NULL, amenities JSON DEFAULT NULL, has_camera TINYINT(1) NOT NULL, has_lighting TINYINT(1) NOT NULL, has_evcharging TINYINT(1) NOT NULL, image_url VARCHAR(500) DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', updated_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_AB6C607B7E3C61F9 (owner_id), INDEX IDX_AB6C607B1B5771DD (is_active), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE payments (id VARCHAR(36) NOT NULL, reservation_id VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, transaction_id VARCHAR(50) NOT NULL, amount NUMERIC(10, 2) NOT NULL, currency VARCHAR(3) NOT NULL, status VARCHAR(50) NOT NULL, payment_method VARCHAR(50) NOT NULL, card_token VARCHAR(255) DEFAULT NULL, stripe_payment_intent_id VARCHAR(255) DEFAULT NULL, paypal_order_id VARCHAR(255) DEFAULT NULL, metadata JSON DEFAULT NULL, failure_reason LONGTEXT DEFAULT NULL, processed_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', refunded_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', refunded_amount NUMERIC(10, 2) DEFAULT NULL, refund_reason VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', updated_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_65D29B322FC0CB0F (transaction_id), UNIQUE INDEX UNIQ_65D29B32B83297E7 (reservation_id), INDEX IDX_65D29B32A76ED395 (user_id), INDEX IDX_65D29B32B83297E7 (reservation_id), INDEX IDX_65D29B327B00651C (status), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE reservations (id VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, parking_id VARCHAR(36) NOT NULL, parking_space_id VARCHAR(36) DEFAULT NULL, reservation_code VARCHAR(50) NOT NULL, start_time DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', end_time DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', status VARCHAR(50) NOT NULL, total_price NUMERIC(10, 2) NOT NULL, notes LONGTEXT DEFAULT NULL, vehicle_registration VARCHAR(50) DEFAULT NULL, vehicle_type VARCHAR(100) DEFAULT NULL, checkin_time DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', checkout_time DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', is_recurring TINYINT(1) NOT NULL, recurring_pattern VARCHAR(50) DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', updated_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', cancelled_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', cancellation_reason VARCHAR(255) DEFAULT NULL, UNIQUE INDEX UNIQ_4DA239612CFDF0 (reservation_code), INDEX IDX_4DA23945DF8272 (parking_space_id), INDEX IDX_4DA239A76ED395 (user_id), INDEX IDX_4DA239F17B2DD (parking_id), INDEX IDX_4DA2397B00651C (status), INDEX IDX_4DA239502DF587 (start_time), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE `users` (id VARCHAR(36) NOT NULL, email VARCHAR(255) NOT NULL, password VARCHAR(255) NOT NULL, first_name VARCHAR(255) NOT NULL, last_name VARCHAR(255) NOT NULL, phone VARCHAR(20) DEFAULT NULL, roles JSON NOT NULL, is_active TINYINT(1) NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', updated_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', last_login_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', email_verified TINYINT(1) NOT NULL, email_verification_token VARCHAR(255) DEFAULT NULL, UNIQUE INDEX UNIQ_1483A5E9E7927C74 (email), INDEX IDX_1483A5E9E7927C74 (email), INDEX IDX_1483A5E91B5771DD (is_active), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE audit_logs ADD CONSTRAINT FK_D62F2858A76ED395 FOREIGN KEY (user_id) REFERENCES `users` (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE notifications ADD CONSTRAINT FK_6000B0D3A76ED395 FOREIGN KEY (user_id) REFERENCES `users` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE parking_spaces ADD CONSTRAINT FK_893C47E5F17B2DD FOREIGN KEY (parking_id) REFERENCES parkings (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE parkings ADD CONSTRAINT FK_AB6C607B7E3C61F9 FOREIGN KEY (owner_id) REFERENCES `users` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE payments ADD CONSTRAINT FK_65D29B32B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE payments ADD CONSTRAINT FK_65D29B32A76ED395 FOREIGN KEY (user_id) REFERENCES `users` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE reservations ADD CONSTRAINT FK_4DA239A76ED395 FOREIGN KEY (user_id) REFERENCES `users` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE reservations ADD CONSTRAINT FK_4DA239F17B2DD FOREIGN KEY (parking_id) REFERENCES parkings (id)');
        $this->addSql('ALTER TABLE reservations ADD CONSTRAINT FK_4DA23945DF8272 FOREIGN KEY (parking_space_id) REFERENCES parking_spaces (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE audit_logs DROP FOREIGN KEY FK_D62F2858A76ED395');
        $this->addSql('ALTER TABLE notifications DROP FOREIGN KEY FK_6000B0D3A76ED395');
        $this->addSql('ALTER TABLE parking_spaces DROP FOREIGN KEY FK_893C47E5F17B2DD');
        $this->addSql('ALTER TABLE parkings DROP FOREIGN KEY FK_AB6C607B7E3C61F9');
        $this->addSql('ALTER TABLE payments DROP FOREIGN KEY FK_65D29B32B83297E7');
        $this->addSql('ALTER TABLE payments DROP FOREIGN KEY FK_65D29B32A76ED395');
        $this->addSql('ALTER TABLE reservations DROP FOREIGN KEY FK_4DA239A76ED395');
        $this->addSql('ALTER TABLE reservations DROP FOREIGN KEY FK_4DA239F17B2DD');
        $this->addSql('ALTER TABLE reservations DROP FOREIGN KEY FK_4DA23945DF8272');
        $this->addSql('DROP TABLE audit_logs');
        $this->addSql('DROP TABLE notifications');
        $this->addSql('DROP TABLE parking_spaces');
        $this->addSql('DROP TABLE parkings');
        $this->addSql('DROP TABLE payments');
        $this->addSql('DROP TABLE reservations');
        $this->addSql('DROP TABLE `users`');
    }
}
