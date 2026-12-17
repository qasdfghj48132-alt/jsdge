-- Выполнить один раз в уже существующей базе uyutny_bereg.
-- Перед запуском выберите свою базу данных в phpMyAdmin.

ALTER TABLE users
    ADD COLUMN is_admin TINYINT(1) NOT NULL DEFAULT 0 AFTER avatar;

CREATE TABLE IF NOT EXISTS room_types (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(80) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_room_types_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rooms (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    type_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    description TEXT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    min_guests TINYINT UNSIGNED NOT NULL DEFAULT 1,
    max_guests TINYINT UNSIGNED NOT NULL DEFAULT 2,
    extra_bed TINYINT(1) NOT NULL DEFAULT 0,
    image VARCHAR(255) NOT NULL DEFAULT 'images/room.jpg',
    image_alt VARCHAR(180) NOT NULL DEFAULT '',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_rooms_type (type_id),
    CONSTRAINT fk_rooms_type FOREIGN KEY (type_id)
        REFERENCES room_types(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    description VARCHAR(255) NOT NULL DEFAULT '',
    price DECIMAL(10,2) NOT NULL DEFAULT 0,
    unit VARCHAR(80) NOT NULL DEFAULT '',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO room_types (name) VALUES ('Стандарт'), ('Комфорт');

INSERT INTO rooms (type_id, name, description, price, min_guests, max_guests, extra_bed, image, image_alt)
SELECT rt.id, 'Стандарт', 'Комфортный номер для одного или двух гостей. Подходит для короткой поездки.', 2500, 1, 2, 0, 'images/room.jpg', 'Светлый стандартный номер с большой кроватью'
FROM room_types rt
WHERE rt.name = 'Стандарт'
  AND NOT EXISTS (SELECT 1 FROM rooms WHERE name = 'Стандарт');

INSERT INTO rooms (type_id, name, description, price, min_guests, max_guests, extra_bed, image, image_alt)
SELECT rt.id, 'Комфорт', 'Больше пространства, зона отдыха и дополнительное место по запросу.', 3400, 1, 3, 1, 'images/room.jpg', 'Уютный номер повышенной комфортности'
FROM room_types rt
WHERE rt.name = 'Комфорт'
  AND NOT EXISTS (SELECT 1 FROM rooms WHERE name = 'Комфорт');

INSERT INTO services (name, description, price, unit)
SELECT 'Завтрак', 'Домашний завтрак на одного гостя.', 450, 'на одного гостя'
WHERE NOT EXISTS (SELECT 1 FROM services WHERE name = 'Завтрак');

INSERT INTO services (name, description, price, unit)
SELECT 'Дополнительное место', 'Дополнительное спальное место в номере.', 700, 'за ночь'
WHERE NOT EXISTS (SELECT 1 FROM services WHERE name = 'Дополнительное место');

INSERT INTO services (name, description, price, unit)
SELECT 'Раннее заселение', 'При наличии свободного номера.', 500, 'от'
WHERE NOT EXISTS (SELECT 1 FROM services WHERE name = 'Раннее заселение');
