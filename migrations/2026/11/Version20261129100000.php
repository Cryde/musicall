<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The user_teacher_* tables, unused since the teacher profile became a teaching service (#1318), are dropped (#1405).
 * down() rebuilds them from the teaching services, so a rollback of #1318 that follows still finds its data.
 */
final class Version20261129100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'M-1405: drop the user_teacher_* tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP TABLE user_teacher_profile_instrument');
        $this->addSql('DROP TABLE user_teacher_profile_style');
        $this->addSql('DROP TABLE user_teacher_profile_media');
        $this->addSql('DROP TABLE user_teacher_profile_location');
        $this->addSql('DROP TABLE user_teacher_profile_pricing');
        $this->addSql('DROP TABLE user_teacher_profile_package');
        $this->addSql('DROP TABLE user_teacher_availability');
        $this->addSql('DROP TABLE user_teacher_social_link');
        $this->addSql('DROP TABLE user_teacher_profile');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TABLE user_teacher_profile (id CHAR(36) NOT NULL, description LONGTEXT DEFAULT NULL, years_of_experience INT DEFAULT NULL, student_levels JSON NOT NULL, age_groups JSON NOT NULL, course_title VARCHAR(255) DEFAULT NULL, offers_trial TINYINT NOT NULL, trial_price INT DEFAULT NULL, creation_datetime DATETIME NOT NULL, update_datetime DATETIME DEFAULT NULL, user_id CHAR(36) NOT NULL, view_cache_id INT DEFAULT NULL, level_goals JSON NOT NULL, songs JSON NOT NULL, UNIQUE INDEX unique_teacher_profile_user (user_id), UNIQUE INDEX UNIQ_5E494BC1F91C231C (view_cache_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE user_teacher_profile_instrument (id CHAR(36) NOT NULL, teacher_profile_id CHAR(36) NOT NULL, instrument_id CHAR(36) NOT NULL, UNIQUE INDEX teacher_profile_instrument_unique (teacher_profile_id, instrument_id), INDEX IDX_6B14C2EA46E5B018 (teacher_profile_id), INDEX IDX_6B14C2EACF11D9C (instrument_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE user_teacher_profile_style (teacher_profile_id CHAR(36) NOT NULL, style_id CHAR(36) NOT NULL, INDEX IDX_CC2CE4B246E5B018 (teacher_profile_id), INDEX IDX_CC2CE4B2BACD6074 (style_id), PRIMARY KEY (teacher_profile_id, style_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE user_teacher_profile_media (id CHAR(36) NOT NULL, platform VARCHAR(20) NOT NULL, url VARCHAR(500) NOT NULL, embed_id VARCHAR(255) NOT NULL, title VARCHAR(255) DEFAULT NULL, thumbnail_image_name VARCHAR(255) DEFAULT NULL, position INT NOT NULL, creation_datetime DATETIME NOT NULL, teacher_profile_id CHAR(36) NOT NULL, INDEX IDX_95BDFDD446E5B018 (teacher_profile_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE user_teacher_profile_location (id CHAR(36) NOT NULL, type VARCHAR(20) NOT NULL, address VARCHAR(255) DEFAULT NULL, city VARCHAR(100) DEFAULT NULL, country VARCHAR(100) DEFAULT NULL, latitude VARCHAR(255) DEFAULT NULL, longitude VARCHAR(255) DEFAULT NULL, radius INT DEFAULT NULL, teacher_profile_id CHAR(36) NOT NULL, INDEX IDX_4C025C3646E5B018 (teacher_profile_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE user_teacher_profile_pricing (id CHAR(36) NOT NULL, duration VARCHAR(10) NOT NULL, price INT NOT NULL, teacher_profile_id CHAR(36) NOT NULL, UNIQUE INDEX teacher_profile_duration_unique (teacher_profile_id, duration), INDEX IDX_CECD016A46E5B018 (teacher_profile_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE user_teacher_profile_package (id CHAR(36) NOT NULL, title VARCHAR(100) NOT NULL, description LONGTEXT DEFAULT NULL, sessions_count INT DEFAULT NULL, price INT NOT NULL, teacher_profile_id CHAR(36) NOT NULL, INDEX IDX_F554CACC46E5B018 (teacher_profile_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE user_teacher_availability (id CHAR(36) NOT NULL, day_of_week VARCHAR(10) NOT NULL, start_time TIME NOT NULL, end_time TIME NOT NULL, teacher_profile_id CHAR(36) NOT NULL, INDEX IDX_174985F246E5B018 (teacher_profile_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE user_teacher_social_link (id INT AUTO_INCREMENT NOT NULL, platform VARCHAR(20) NOT NULL, url VARCHAR(500) NOT NULL, creation_datetime DATETIME NOT NULL, teacher_profile_id CHAR(36) NOT NULL, UNIQUE INDEX unique_teacher_profile_platform (teacher_profile_id, platform), INDEX IDX_852299AD46E5B018 (teacher_profile_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE user_teacher_profile ADD CONSTRAINT FK_5E494BC1A76ED395 FOREIGN KEY (user_id) REFERENCES fos_user (id)');
        $this->addSql('ALTER TABLE user_teacher_profile ADD CONSTRAINT FK_5E494BC1F91C231C FOREIGN KEY (view_cache_id) REFERENCES view_cache (id)');
        $this->addSql('ALTER TABLE user_teacher_profile_instrument ADD CONSTRAINT FK_6B14C2EA46E5B018 FOREIGN KEY (teacher_profile_id) REFERENCES user_teacher_profile (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_teacher_profile_instrument ADD CONSTRAINT FK_6B14C2EACF11D9C FOREIGN KEY (instrument_id) REFERENCES attribute_instrument (id)');
        $this->addSql('ALTER TABLE user_teacher_profile_style ADD CONSTRAINT FK_CC2CE4B246E5B018 FOREIGN KEY (teacher_profile_id) REFERENCES user_teacher_profile (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_teacher_profile_style ADD CONSTRAINT FK_CC2CE4B2BACD6074 FOREIGN KEY (style_id) REFERENCES attribute_style (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_teacher_profile_media ADD CONSTRAINT FK_95BDFDD446E5B018 FOREIGN KEY (teacher_profile_id) REFERENCES user_teacher_profile (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_teacher_profile_location ADD CONSTRAINT FK_4C025C3646E5B018 FOREIGN KEY (teacher_profile_id) REFERENCES user_teacher_profile (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_teacher_profile_pricing ADD CONSTRAINT FK_CECD016A46E5B018 FOREIGN KEY (teacher_profile_id) REFERENCES user_teacher_profile (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_teacher_profile_package ADD CONSTRAINT FK_F554CACC46E5B018 FOREIGN KEY (teacher_profile_id) REFERENCES user_teacher_profile (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_teacher_availability ADD CONSTRAINT FK_174985F246E5B018 FOREIGN KEY (teacher_profile_id) REFERENCES user_teacher_profile (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_teacher_social_link ADD CONSTRAINT FK_852299AD46E5B018 FOREIGN KEY (teacher_profile_id) REFERENCES user_teacher_profile (id) ON DELETE CASCADE');

        // view_cache_id stays null: the service owns the view cache since #1318, which left the old rows without one.
        // The experience goes back to a count of years the way #1453's down() does it.
        $this->addSql("INSERT INTO user_teacher_profile (id, user_id, course_title, description, years_of_experience, student_levels, age_groups, level_goals, songs, offers_trial, trial_price, creation_datetime, update_datetime)
            SELECT id, user_id, headline, description, YEAR(CURDATE()) - experience_start_year,
                COALESCE(JSON_EXTRACT(details, '$.student_levels'), '[]'),
                COALESCE(JSON_EXTRACT(details, '$.age_groups'), '[]'),
                COALESCE(JSON_EXTRACT(details, '$.level_goals'), '[]'),
                COALESCE(JSON_EXTRACT(details, '$.songs'), '[]'),
                IF(JSON_VALUE(details, '$.offers_trial') = 1, 1, 0),
                JSON_VALUE(details, '$.trial_price'),
                creation_datetime, update_datetime
            FROM service WHERE kind = 'teaching'");
        $this->addSql("INSERT INTO user_teacher_profile_instrument (id, teacher_profile_id, instrument_id) SELECT id, service_id, instrument_id FROM service_instrument WHERE service_id IN (SELECT id FROM service WHERE kind = 'teaching')");
        $this->addSql("INSERT INTO user_teacher_profile_style (teacher_profile_id, style_id) SELECT service_id, style_id FROM service_style WHERE service_id IN (SELECT id FROM service WHERE kind = 'teaching')");
        $this->addSql("INSERT INTO user_teacher_profile_media (id, teacher_profile_id, platform, url, embed_id, title, thumbnail_image_name, position, creation_datetime) SELECT id, service_id, platform, url, embed_id, title, thumbnail_image_name, position, creation_datetime FROM service_media WHERE service_id IN (SELECT id FROM service WHERE kind = 'teaching')");
        $this->addSql("INSERT INTO user_teacher_profile_location (id, teacher_profile_id, type, address, city, country, latitude, longitude, radius)
            SELECT id, service_id, CASE type WHEN 'at_my_place' THEN 'teacher_place' WHEN 'at_client_place' THEN 'student_place' ELSE 'online' END, address, city, country, latitude, longitude, radius
            FROM service_place WHERE service_id IN (SELECT id FROM service WHERE kind = 'teaching')");
        $this->addSql("INSERT INTO user_teacher_profile_pricing (id, teacher_profile_id, duration, price)
            SELECT id, service_id, CASE quantity WHEN 30 THEN '30min' WHEN 60 THEN '1h' WHEN 90 THEN '1h30' ELSE '2h' END, price
            FROM service_offer WHERE unit = 'lesson' AND service_id IN (SELECT id FROM service WHERE kind = 'teaching')");
        $this->addSql("INSERT INTO user_teacher_profile_package (id, teacher_profile_id, title, description, sessions_count, price)
            SELECT id, service_id, COALESCE(title, ''), description, quantity, price
            FROM service_offer WHERE unit = 'package' AND service_id IN (SELECT id FROM service WHERE kind = 'teaching')");
        $this->addSql("INSERT INTO user_teacher_availability (id, teacher_profile_id, day_of_week, start_time, end_time) SELECT id, service_id, day_of_week, start_time, end_time FROM service_availability WHERE service_id IN (SELECT id FROM service WHERE kind = 'teaching')");
        $this->addSql("INSERT INTO user_teacher_social_link (id, teacher_profile_id, platform, url, creation_datetime) SELECT id, service_id, platform, url, creation_datetime FROM service_link WHERE service_id IN (SELECT id FROM service WHERE kind = 'teaching')");
    }
}
