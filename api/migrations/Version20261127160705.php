<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261127160705 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée le schéma initial de l’API Shop Everything Blossom.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE address (id CHAR(36) NOT NULL, label VARCHAR(80) NOT NULL, recipient_name VARCHAR(160) NOT NULL, phone VARCHAR(40) NOT NULL, country_code VARCHAR(2) NOT NULL, city VARCHAR(120) NOT NULL, region VARCHAR(120) DEFAULT NULL, address_line1 VARCHAR(190) NOT NULL, address_line2 VARCHAR(190) DEFAULT NULL, postal_code VARCHAR(30) DEFAULT NULL, default_shipping TINYINT DEFAULT 0 NOT NULL, default_billing TINYINT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, user_id CHAR(36) NOT NULL, INDEX IDX_D4E6F81A76ED395 (user_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE campaign_banner (image_path VARCHAR(180) NOT NULL, mobile_image_path VARCHAR(180) DEFAULT NULL, position INT DEFAULT 0 NOT NULL, active TINYINT DEFAULT 1 NOT NULL, starts_at DATETIME DEFAULT NULL, ends_at DATETIME DEFAULT NULL, id CHAR(36) NOT NULL, INDEX idx_campaign_banner_active_window (active, starts_at, ends_at), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE campaign_banner_translation (locale VARCHAR(2) NOT NULL, heading VARCHAR(180) NOT NULL, body LONGTEXT DEFAULT NULL, call_to_action_label VARCHAR(80) DEFAULT NULL, call_to_action_reference VARCHAR(500) DEFAULT NULL, id CHAR(36) NOT NULL, banner_id CHAR(36) NOT NULL, UNIQUE INDEX uniq_campaign_banner_translation_locale (banner_id, locale), INDEX IDX_77ED0C51684EC833 (banner_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE cart_item (quantity INT NOT NULL, id CHAR(36) NOT NULL, cart_id CHAR(36) NOT NULL, variant_id CHAR(36) NOT NULL, UNIQUE INDEX uniq_cart_variant (cart_id, variant_id), INDEX IDX_F0FE25271AD5CDBF (cart_id), INDEX IDX_F0FE25273B69A9AF (variant_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE category (id CHAR(36) NOT NULL, slug VARCHAR(180) NOT NULL, active TINYINT DEFAULT 1 NOT NULL, created_at DATETIME NOT NULL, parent_id CHAR(36) DEFAULT NULL, UNIQUE INDEX uniq_category_slug (slug), INDEX IDX_64C19C1727ACA70 (parent_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE category_translation (id CHAR(36) NOT NULL, locale VARCHAR(2) NOT NULL, name VARCHAR(180) NOT NULL, description LONGTEXT DEFAULT NULL, seo_title VARCHAR(180) DEFAULT NULL, seo_description VARCHAR(320) DEFAULT NULL, category_id CHAR(36) NOT NULL, UNIQUE INDEX uniq_category_translation_locale (category_id, locale), INDEX IDX_3F2070412469DE2 (category_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE cms_page (page_key VARCHAR(100) NOT NULL, published TINYINT DEFAULT 0 NOT NULL, published_at DATETIME DEFAULT NULL, id CHAR(36) NOT NULL, UNIQUE INDEX uniq_cms_page_key (page_key), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE cms_page_translation (locale VARCHAR(2) NOT NULL, title VARCHAR(180) NOT NULL, slug VARCHAR(180) DEFAULT NULL, body LONGTEXT NOT NULL, seo_title VARCHAR(180) DEFAULT NULL, seo_description VARCHAR(320) DEFAULT NULL, id CHAR(36) NOT NULL, page_id CHAR(36) NOT NULL, UNIQUE INDEX uniq_cms_page_translation_locale (page_id, locale), INDEX IDX_33CAFA67C4663E4 (page_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE contact_message (name VARCHAR(160) NOT NULL, email VARCHAR(190) NOT NULL, subject VARCHAR(180) NOT NULL, message LONGTEXT NOT NULL, locale VARCHAR(2) NOT NULL, status VARCHAR(30) NOT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, INDEX idx_contact_message_status (status, created_at), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE coupon (code VARCHAR(80) NOT NULL, discount_type VARCHAR(20) NOT NULL, discount_value INT NOT NULL, currency VARCHAR(3) DEFAULT NULL, starts_at DATETIME DEFAULT NULL, ends_at DATETIME DEFAULT NULL, usage_limit INT DEFAULT NULL, usage_count INT DEFAULT 0 NOT NULL, active TINYINT DEFAULT 1 NOT NULL, id CHAR(36) NOT NULL, UNIQUE INDEX uniq_coupon_code (code), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE coupon_redemption (discount_minor INT NOT NULL, currency VARCHAR(3) NOT NULL, redeemed_at DATETIME NOT NULL, id CHAR(36) NOT NULL, coupon_id CHAR(36) NOT NULL, order_id CHAR(36) NOT NULL, user_id CHAR(36) DEFAULT NULL, UNIQUE INDEX uniq_coupon_order_redemption (coupon_id, order_id), INDEX IDX_4DC2052266C5951B (coupon_id), INDEX IDX_4DC205228D9F6D38 (order_id), INDEX IDX_4DC20522A76ED395 (user_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE coupon_translation (locale VARCHAR(2) NOT NULL, label VARCHAR(180) NOT NULL, description LONGTEXT DEFAULT NULL, id CHAR(36) NOT NULL, coupon_id CHAR(36) NOT NULL, UNIQUE INDEX uniq_coupon_translation_locale (coupon_id, locale), INDEX IDX_C30FD6C866C5951B (coupon_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE customer_order (order_number VARCHAR(40) NOT NULL, email VARCHAR(190) NOT NULL, status VARCHAR(40) NOT NULL, currency VARCHAR(3) NOT NULL, subtotal_minor INT NOT NULL, discount_minor INT DEFAULT 0 NOT NULL, shipping_minor INT DEFAULT 0 NOT NULL, total_minor INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, id CHAR(36) NOT NULL, customer_id CHAR(36) DEFAULT NULL, INDEX idx_order_created_status (created_at, status), UNIQUE INDEX uniq_order_number (order_number), INDEX IDX_3B1CE6A39395C3F3 (customer_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE faq_item (position INT DEFAULT 0 NOT NULL, published TINYINT DEFAULT 1 NOT NULL, id CHAR(36) NOT NULL, INDEX idx_faq_item_published_position (published, position), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE faq_translation (locale VARCHAR(2) NOT NULL, question VARCHAR(240) NOT NULL, answer LONGTEXT NOT NULL, id CHAR(36) NOT NULL, faq_item_id CHAR(36) NOT NULL, UNIQUE INDEX uniq_faq_translation_locale (faq_item_id, locale), INDEX IDX_50A6685691E3905 (faq_item_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE inventory_movement (id CHAR(36) NOT NULL, quantity_delta INT NOT NULL, reason VARCHAR(80) NOT NULL, reference VARCHAR(190) DEFAULT NULL, created_at DATETIME NOT NULL, variant_id CHAR(36) NOT NULL, INDEX IDX_40972F663B69A9AF (variant_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE inventory_stock (id CHAR(36) NOT NULL, on_hand INT DEFAULT 0 NOT NULL, reserved INT DEFAULT 0 NOT NULL, updated_at DATETIME NOT NULL, variant_id CHAR(36) NOT NULL, UNIQUE INDEX UNIQ_97AAFD603B69A9AF (variant_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE newsletter_subscriber (email VARCHAR(190) NOT NULL, locale VARCHAR(2) NOT NULL, consent_at DATETIME NOT NULL, confirmed_at DATETIME DEFAULT NULL, unsubscribed_at DATETIME DEFAULT NULL, id CHAR(36) NOT NULL, UNIQUE INDEX uniq_newsletter_email (email), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE order_address (type VARCHAR(20) NOT NULL, recipient_name VARCHAR(160) NOT NULL, phone VARCHAR(40) NOT NULL, country_code VARCHAR(2) NOT NULL, city VARCHAR(120) NOT NULL, region VARCHAR(120) DEFAULT NULL, address_line1 VARCHAR(190) NOT NULL, address_line2 VARCHAR(190) DEFAULT NULL, postal_code VARCHAR(30) DEFAULT NULL, id CHAR(36) NOT NULL, order_id CHAR(36) NOT NULL, INDEX IDX_FB34C6CA8D9F6D38 (order_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE order_item (product_id CHAR(36) DEFAULT NULL, variant_id CHAR(36) DEFAULT NULL, product_name VARCHAR(180) NOT NULL, variant_label VARCHAR(180) DEFAULT NULL, sku VARCHAR(80) NOT NULL, variant_options JSON NOT NULL, unit_price_minor INT NOT NULL, quantity INT NOT NULL, line_total_minor INT NOT NULL, currency VARCHAR(3) NOT NULL, id CHAR(36) NOT NULL, order_id CHAR(36) NOT NULL, INDEX IDX_52EA1F098D9F6D38 (order_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE order_status_history (status VARCHAR(40) NOT NULL, note VARCHAR(500) DEFAULT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, order_id CHAR(36) NOT NULL, INDEX IDX_471AD77E8D9F6D38 (order_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE payment (provider VARCHAR(80) NOT NULL, provider_reference VARCHAR(190) DEFAULT NULL, status VARCHAR(40) NOT NULL, amount_minor INT NOT NULL, currency VARCHAR(3) NOT NULL, idempotency_key VARCHAR(100) DEFAULT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, order_id CHAR(36) NOT NULL, INDEX idx_payment_provider_reference (provider, provider_reference), UNIQUE INDEX uniq_payment_idempotency_key (idempotency_key), INDEX IDX_6D28840D8D9F6D38 (order_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE permission (id CHAR(36) NOT NULL, module VARCHAR(80) NOT NULL, action VARCHAR(80) NOT NULL, label VARCHAR(160) NOT NULL, active TINYINT DEFAULT 1 NOT NULL, UNIQUE INDEX uniq_permission_module_action (module, action), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE product (id CHAR(36) NOT NULL, slug VARCHAR(180) NOT NULL, active TINYINT DEFAULT 1 NOT NULL, featured TINYINT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX uniq_product_slug (slug), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE product_category (product_id CHAR(36) NOT NULL, category_id CHAR(36) NOT NULL, INDEX IDX_CDFC73564584665A (product_id), INDEX IDX_CDFC735612469DE2 (category_id), PRIMARY KEY (product_id, category_id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE product_image (id CHAR(36) NOT NULL, path VARCHAR(500) NOT NULL, position INT DEFAULT 0 NOT NULL, cover TINYINT DEFAULT 0 NOT NULL, product_id CHAR(36) NOT NULL, INDEX IDX_64617F034584665A (product_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE product_image_translation (id CHAR(36) NOT NULL, locale VARCHAR(2) NOT NULL, alt_text VARCHAR(250) NOT NULL, image_id CHAR(36) NOT NULL, UNIQUE INDEX uniq_product_image_translation_locale (image_id, locale), INDEX IDX_CF3A3CB23DA5256D (image_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE product_review (rating INT NOT NULL, locale VARCHAR(2) NOT NULL, title VARCHAR(180) DEFAULT NULL, content LONGTEXT NOT NULL, status VARCHAR(30) NOT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, product_id CHAR(36) NOT NULL, author_id CHAR(36) DEFAULT NULL, INDEX idx_review_product_status (product_id, status), INDEX IDX_1B3FC0624584665A (product_id), INDEX IDX_1B3FC062F675F31B (author_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE product_translation (id CHAR(36) NOT NULL, locale VARCHAR(2) NOT NULL, name VARCHAR(180) NOT NULL, description LONGTEXT DEFAULT NULL, seo_title VARCHAR(180) DEFAULT NULL, seo_description VARCHAR(320) DEFAULT NULL, product_id CHAR(36) NOT NULL, UNIQUE INDEX uniq_product_translation_locale (product_id, locale), INDEX IDX_1846DB704584665A (product_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE product_variant (id CHAR(36) NOT NULL, sku VARCHAR(80) NOT NULL, options JSON NOT NULL, price_minor INT NOT NULL, currency VARCHAR(3) NOT NULL, active TINYINT DEFAULT 1 NOT NULL, product_id CHAR(36) NOT NULL, UNIQUE INDEX uniq_product_variant_sku (sku), INDEX IDX_209AA41D4584665A (product_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE refresh_token (token_hash VARCHAR(64) NOT NULL, family_id CHAR(36) NOT NULL, expires_at DATETIME NOT NULL, revoked_at DATETIME DEFAULT NULL, replaced_by_hash VARCHAR(64) DEFAULT NULL, created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL, INDEX idx_refresh_token_family (family_id), UNIQUE INDEX uniq_refresh_token_hash (token_hash), INDEX IDX_C74F2195A76ED395 (user_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE shipment (method_code VARCHAR(80) NOT NULL, carrier VARCHAR(120) DEFAULT NULL, tracking_number VARCHAR(160) DEFAULT NULL, status VARCHAR(40) NOT NULL, cost_minor INT NOT NULL, currency VARCHAR(3) NOT NULL, shipped_at DATETIME DEFAULT NULL, delivered_at DATETIME DEFAULT NULL, id CHAR(36) NOT NULL, order_id CHAR(36) NOT NULL, INDEX idx_shipment_tracking (tracking_number), INDEX IDX_2CB20DC8D9F6D38 (order_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE shopping_cart (guest_token_hash VARCHAR(64) DEFAULT NULL, expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, id CHAR(36) NOT NULL, user_id CHAR(36) DEFAULT NULL, UNIQUE INDEX UNIQ_72AAD4F68EA4074B (guest_token_hash), INDEX idx_cart_expiration (expires_at), INDEX IDX_72AAD4F6A76ED395 (user_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE site_setting (setting_key VARCHAR(120) NOT NULL, value JSON NOT NULL, updated_at DATETIME NOT NULL, id CHAR(36) NOT NULL, UNIQUE INDEX uniq_site_setting_key (setting_key), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user_account (id CHAR(36) NOT NULL, email VARCHAR(190) NOT NULL, password VARCHAR(255) NOT NULL, active TINYINT DEFAULT 1 NOT NULL, email_verified_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX uniq_user_email (email), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user_role_assignment (user_id CHAR(36) NOT NULL, role_id CHAR(36) NOT NULL, INDEX IDX_AD2D4219A76ED395 (user_id), INDEX IDX_AD2D4219D60322AC (role_id), PRIMARY KEY (user_id, role_id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user_role (id CHAR(36) NOT NULL, code VARCHAR(80) NOT NULL, name VARCHAR(120) NOT NULL, active TINYINT DEFAULT 1 NOT NULL, UNIQUE INDEX uniq_role_code (code), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE role_permission_assignment (role_id CHAR(36) NOT NULL, permission_id CHAR(36) NOT NULL, INDEX IDX_C76611E6D60322AC (role_id), INDEX IDX_C76611E6FED90CCA (permission_id), PRIMARY KEY (role_id, permission_id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE wishlist (created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL, INDEX IDX_9CE12A31A76ED395 (user_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE wishlist_item (created_at DATETIME NOT NULL, id CHAR(36) NOT NULL, wishlist_id CHAR(36) NOT NULL, product_id CHAR(36) NOT NULL, UNIQUE INDEX uniq_wishlist_product (wishlist_id, product_id), INDEX IDX_6424F4E8FB8E54CD (wishlist_id), INDEX IDX_6424F4E84584665A (product_id), PRIMARY KEY (id)) ENGINE = InnoDB DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE address ADD CONSTRAINT FK_D4E6F81A76ED395 FOREIGN KEY (user_id) REFERENCES user_account (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE campaign_banner_translation ADD CONSTRAINT FK_77ED0C51684EC833 FOREIGN KEY (banner_id) REFERENCES campaign_banner (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE cart_item ADD CONSTRAINT FK_F0FE25271AD5CDBF FOREIGN KEY (cart_id) REFERENCES shopping_cart (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE cart_item ADD CONSTRAINT FK_F0FE25273B69A9AF FOREIGN KEY (variant_id) REFERENCES product_variant (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE category ADD CONSTRAINT FK_64C19C1727ACA70 FOREIGN KEY (parent_id) REFERENCES category (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE category_translation ADD CONSTRAINT FK_3F2070412469DE2 FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE cms_page_translation ADD CONSTRAINT FK_33CAFA67C4663E4 FOREIGN KEY (page_id) REFERENCES cms_page (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE coupon_redemption ADD CONSTRAINT FK_4DC2052266C5951B FOREIGN KEY (coupon_id) REFERENCES coupon (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE coupon_redemption ADD CONSTRAINT FK_4DC205228D9F6D38 FOREIGN KEY (order_id) REFERENCES customer_order (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE coupon_redemption ADD CONSTRAINT FK_4DC20522A76ED395 FOREIGN KEY (user_id) REFERENCES user_account (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE coupon_translation ADD CONSTRAINT FK_C30FD6C866C5951B FOREIGN KEY (coupon_id) REFERENCES coupon (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE customer_order ADD CONSTRAINT FK_3B1CE6A39395C3F3 FOREIGN KEY (customer_id) REFERENCES user_account (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE faq_translation ADD CONSTRAINT FK_50A6685691E3905 FOREIGN KEY (faq_item_id) REFERENCES faq_item (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE inventory_movement ADD CONSTRAINT FK_40972F663B69A9AF FOREIGN KEY (variant_id) REFERENCES product_variant (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE inventory_stock ADD CONSTRAINT FK_97AAFD603B69A9AF FOREIGN KEY (variant_id) REFERENCES product_variant (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE order_address ADD CONSTRAINT FK_FB34C6CA8D9F6D38 FOREIGN KEY (order_id) REFERENCES customer_order (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE order_item ADD CONSTRAINT FK_52EA1F098D9F6D38 FOREIGN KEY (order_id) REFERENCES customer_order (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE order_status_history ADD CONSTRAINT FK_471AD77E8D9F6D38 FOREIGN KEY (order_id) REFERENCES customer_order (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840D8D9F6D38 FOREIGN KEY (order_id) REFERENCES customer_order (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE product_category ADD CONSTRAINT FK_CDFC73564584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE product_category ADD CONSTRAINT FK_CDFC735612469DE2 FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE product_image ADD CONSTRAINT FK_64617F034584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE product_image_translation ADD CONSTRAINT FK_CF3A3CB23DA5256D FOREIGN KEY (image_id) REFERENCES product_image (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE product_review ADD CONSTRAINT FK_1B3FC0624584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE product_review ADD CONSTRAINT FK_1B3FC062F675F31B FOREIGN KEY (author_id) REFERENCES user_account (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE product_translation ADD CONSTRAINT FK_1846DB704584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE product_variant ADD CONSTRAINT FK_209AA41D4584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE refresh_token ADD CONSTRAINT FK_C74F2195A76ED395 FOREIGN KEY (user_id) REFERENCES user_account (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE shipment ADD CONSTRAINT FK_2CB20DC8D9F6D38 FOREIGN KEY (order_id) REFERENCES customer_order (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE shopping_cart ADD CONSTRAINT FK_72AAD4F6A76ED395 FOREIGN KEY (user_id) REFERENCES user_account (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE user_role_assignment ADD CONSTRAINT FK_AD2D4219A76ED395 FOREIGN KEY (user_id) REFERENCES user_account (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_role_assignment ADD CONSTRAINT FK_AD2D4219D60322AC FOREIGN KEY (role_id) REFERENCES user_role (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE role_permission_assignment ADD CONSTRAINT FK_C76611E6D60322AC FOREIGN KEY (role_id) REFERENCES user_role (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE role_permission_assignment ADD CONSTRAINT FK_C76611E6FED90CCA FOREIGN KEY (permission_id) REFERENCES permission (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE wishlist ADD CONSTRAINT FK_9CE12A31A76ED395 FOREIGN KEY (user_id) REFERENCES user_account (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE wishlist_item ADD CONSTRAINT FK_6424F4E8FB8E54CD FOREIGN KEY (wishlist_id) REFERENCES wishlist (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE wishlist_item ADD CONSTRAINT FK_6424F4E84584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE address DROP FOREIGN KEY FK_D4E6F81A76ED395');
        $this->addSql('ALTER TABLE campaign_banner_translation DROP FOREIGN KEY FK_77ED0C51684EC833');
        $this->addSql('ALTER TABLE cart_item DROP FOREIGN KEY FK_F0FE25271AD5CDBF');
        $this->addSql('ALTER TABLE cart_item DROP FOREIGN KEY FK_F0FE25273B69A9AF');
        $this->addSql('ALTER TABLE category DROP FOREIGN KEY FK_64C19C1727ACA70');
        $this->addSql('ALTER TABLE category_translation DROP FOREIGN KEY FK_3F2070412469DE2');
        $this->addSql('ALTER TABLE cms_page_translation DROP FOREIGN KEY FK_33CAFA67C4663E4');
        $this->addSql('ALTER TABLE coupon_redemption DROP FOREIGN KEY FK_4DC2052266C5951B');
        $this->addSql('ALTER TABLE coupon_redemption DROP FOREIGN KEY FK_4DC205228D9F6D38');
        $this->addSql('ALTER TABLE coupon_redemption DROP FOREIGN KEY FK_4DC20522A76ED395');
        $this->addSql('ALTER TABLE coupon_translation DROP FOREIGN KEY FK_C30FD6C866C5951B');
        $this->addSql('ALTER TABLE customer_order DROP FOREIGN KEY FK_3B1CE6A39395C3F3');
        $this->addSql('ALTER TABLE faq_translation DROP FOREIGN KEY FK_50A6685691E3905');
        $this->addSql('ALTER TABLE inventory_movement DROP FOREIGN KEY FK_40972F663B69A9AF');
        $this->addSql('ALTER TABLE inventory_stock DROP FOREIGN KEY FK_97AAFD603B69A9AF');
        $this->addSql('ALTER TABLE order_address DROP FOREIGN KEY FK_FB34C6CA8D9F6D38');
        $this->addSql('ALTER TABLE order_item DROP FOREIGN KEY FK_52EA1F098D9F6D38');
        $this->addSql('ALTER TABLE order_status_history DROP FOREIGN KEY FK_471AD77E8D9F6D38');
        $this->addSql('ALTER TABLE payment DROP FOREIGN KEY FK_6D28840D8D9F6D38');
        $this->addSql('ALTER TABLE product_category DROP FOREIGN KEY FK_CDFC73564584665A');
        $this->addSql('ALTER TABLE product_category DROP FOREIGN KEY FK_CDFC735612469DE2');
        $this->addSql('ALTER TABLE product_image DROP FOREIGN KEY FK_64617F034584665A');
        $this->addSql('ALTER TABLE product_image_translation DROP FOREIGN KEY FK_CF3A3CB23DA5256D');
        $this->addSql('ALTER TABLE product_review DROP FOREIGN KEY FK_1B3FC0624584665A');
        $this->addSql('ALTER TABLE product_review DROP FOREIGN KEY FK_1B3FC062F675F31B');
        $this->addSql('ALTER TABLE product_translation DROP FOREIGN KEY FK_1846DB704584665A');
        $this->addSql('ALTER TABLE product_variant DROP FOREIGN KEY FK_209AA41D4584665A');
        $this->addSql('ALTER TABLE refresh_token DROP FOREIGN KEY FK_C74F2195A76ED395');
        $this->addSql('ALTER TABLE shipment DROP FOREIGN KEY FK_2CB20DC8D9F6D38');
        $this->addSql('ALTER TABLE shopping_cart DROP FOREIGN KEY FK_72AAD4F6A76ED395');
        $this->addSql('ALTER TABLE user_role_assignment DROP FOREIGN KEY FK_AD2D4219A76ED395');
        $this->addSql('ALTER TABLE user_role_assignment DROP FOREIGN KEY FK_AD2D4219D60322AC');
        $this->addSql('ALTER TABLE role_permission_assignment DROP FOREIGN KEY FK_C76611E6D60322AC');
        $this->addSql('ALTER TABLE role_permission_assignment DROP FOREIGN KEY FK_C76611E6FED90CCA');
        $this->addSql('ALTER TABLE wishlist DROP FOREIGN KEY FK_9CE12A31A76ED395');
        $this->addSql('ALTER TABLE wishlist_item DROP FOREIGN KEY FK_6424F4E8FB8E54CD');
        $this->addSql('ALTER TABLE wishlist_item DROP FOREIGN KEY FK_6424F4E84584665A');
        $this->addSql('DROP TABLE address');
        $this->addSql('DROP TABLE campaign_banner');
        $this->addSql('DROP TABLE campaign_banner_translation');
        $this->addSql('DROP TABLE cart_item');
        $this->addSql('DROP TABLE category');
        $this->addSql('DROP TABLE category_translation');
        $this->addSql('DROP TABLE cms_page');
        $this->addSql('DROP TABLE cms_page_translation');
        $this->addSql('DROP TABLE contact_message');
        $this->addSql('DROP TABLE coupon');
        $this->addSql('DROP TABLE coupon_redemption');
        $this->addSql('DROP TABLE coupon_translation');
        $this->addSql('DROP TABLE customer_order');
        $this->addSql('DROP TABLE faq_item');
        $this->addSql('DROP TABLE faq_translation');
        $this->addSql('DROP TABLE inventory_movement');
        $this->addSql('DROP TABLE inventory_stock');
        $this->addSql('DROP TABLE newsletter_subscriber');
        $this->addSql('DROP TABLE order_address');
        $this->addSql('DROP TABLE order_item');
        $this->addSql('DROP TABLE order_status_history');
        $this->addSql('DROP TABLE payment');
        $this->addSql('DROP TABLE permission');
        $this->addSql('DROP TABLE product');
        $this->addSql('DROP TABLE product_category');
        $this->addSql('DROP TABLE product_image');
        $this->addSql('DROP TABLE product_image_translation');
        $this->addSql('DROP TABLE product_review');
        $this->addSql('DROP TABLE product_translation');
        $this->addSql('DROP TABLE product_variant');
        $this->addSql('DROP TABLE refresh_token');
        $this->addSql('DROP TABLE shipment');
        $this->addSql('DROP TABLE shopping_cart');
        $this->addSql('DROP TABLE site_setting');
        $this->addSql('DROP TABLE user_account');
        $this->addSql('DROP TABLE user_role_assignment');
        $this->addSql('DROP TABLE user_role');
        $this->addSql('DROP TABLE role_permission_assignment');
        $this->addSql('DROP TABLE wishlist');
        $this->addSql('DROP TABLE wishlist_item');
    }
}
