-- ============================================================================
-- Events Platform — Seed Data
-- Compatible with MySQL 8.0+ and MariaDB 10.4+ (XAMPP local environment)
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
--
-- Notes:
--   - Idempotent script: uses explicit primary keys with INSERT IGNORE so it
--     can be re-executed safely without duplicating rows.
--   - All relative dates use NOW(), DATE_ADD(), and DATE_SUB() in UTC-05:00
--     (America/Lima) so upcoming and past test scenarios never expire.
--   - Payments are 100% SIMULATED in PEN (S/); zero real financial data.
--   - All SQL comments are in English; user-facing text is in Spanish.
--
-- Demo Credentials (real bcrypt cost=10 hashes generated via PHP password_hash):
--   Admin : admin@eventos.local          / Admin1234!  [SUPUESTO]
--   User 1: ana.quispe@eventos.local     / Demo1234!   [SUPUESTO]
--   User 2: carlos.mendoza@eventos.local / Demo1234!   [SUPUESTO]
--   User 3: lucia.torres@eventos.local   / Demo1234!   [SUPUESTO]
--   User 4: diego.salazar@eventos.local  / Demo1234!   [SUPUESTO]
--   User 5: valeria.rojas@eventos.local  / Demo1234!   [SUPUESTO]
--
-- Private Chat Room Invite Code:
--   Room #3 ("Organizadores Lima"): PRV-7X9K2M
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '-05:00';

USE events_platform;

START TRANSACTION;

-- ============================================================================
-- 1. Categories (8 predefined categories matching docs/03-diseno.md gallery)
-- ============================================================================
INSERT IGNORE INTO categories (id, name, slug, description, is_active) VALUES
  (1, 'Tecnología', 'tecnologia', 'Charlas técnicas, talleres de programación, desarrollo web e innovación digital.', 1),
  (2, 'Música', 'musica', 'Conciertos en vivo, sesiones acústicas, festivales y recitales.', 1),
  (3, 'Deportes', 'deportes', 'Carreras urbanas, torneos locales, caminatas y entrenamiento al aire libre.', 1),
  (4, 'Educación', 'educacion', 'Seminarios académicos, cursos prácticos, mentorías y talleres formativos.', 1),
  (5, 'Arte y Cultura', 'arte-y-cultura', 'Exposiciones, teatro, fotografía, cine independiente y expresiones culturales.', 1),
  (6, 'Gastronomía', 'gastronomia', 'Catas, ferias culinarias, cocina en vivo y rutas gastronómicas.', 1),
  (7, 'Negocios', 'negocios', 'Networking, foros de emprendimiento, liderazgo y gestión empresarial.', 1),
  (8, 'Otros', 'otros', 'Encuentros comunitarios, voluntariado, ferias vecinales y actividades diversas.', 1);

-- ============================================================================
-- 2. Users (1 admin + 5 active demo users; [SUPUESTO] demo emails & avatars)
-- ============================================================================
INSERT IGNORE INTO users (
  id, full_name, email, password_hash, role, status,
  suspension_reason, suspended_at, bio, phone, avatar
) VALUES
  (
    1,
    'Administrador General',
    'admin@eventos.local',
    '$2y$10$2/HakJxzSMM0m6d/upDYWe4BuJsElsLQnKYHMzqZQfL9sSiR5Oet6',
    'admin',
    'active',
    NULL,
    NULL,
    'Administrador general de la plataforma de eventos y moderación de contenidos.',
    NULL,
    NULL
  ),
  (
    2,
    'Ana María Quispe',
    'ana.quispe@eventos.local',
    '$2y$10$XcV4aCB0ITbvLPhUAJwQ..P3NvCbuKNjQKZmtHLoZNfAXGGO6Wpiu',
    'user',
    'active',
    NULL,
    NULL,
    'Desarrolladora web y organizadora de talleres tecnológicos en Lima.',
    '987654321',
    'avatar-01.webp'
  ),
  (
    3,
    'Carlos Mendoza Paredes',
    'carlos.mendoza@eventos.local',
    '$2y$10$O6UEoIRK8NMUOb4t2YXQJuM1/g4bYyV/0l85LaXhLAxugIl2EvVXK',
    'user',
    'active',
    NULL,
    NULL,
    'Arquitecto de software, docente universitario y mentor en comunidades tech.',
    '981234567',
    'avatar-02.webp'
  ),
  (
    4,
    'Lucía Torres Vega',
    'lucia.torres@eventos.local',
    '$2y$10$4Et3MSe8iXmn4IWsLWZsZuAw5qh2EGGqjz6eA/Q91hITYSl3uoV5q',
    'user',
    'active',
    NULL,
    NULL,
    'Gestora cultural y productora de conciertos acústicos y exposiciones.',
    '992345678',
    NULL
  ),
  (
    5,
    'Diego Salazar Huamán',
    'diego.salazar@eventos.local',
    '$2y$10$5ev8BXT/2DQvZtOTH88bjuqPN1KXYSeh74Dv.LZt803MKPYb3kxby',
    'user',
    'active',
    NULL,
    NULL,
    'Cocinero e impulsor de ferias gastronómicas y eventos culturales.',
    '976543210',
    'avatar-03.webp'
  ),
  (
    6,
    'Valeria Rojas Castillo',
    'valeria.rojas@eventos.local',
    '$2y$10$81tvKtRt7hSX5WIYRPt06Osg2MX3VSebkkeIHy7DVURnGIveQ.6v.',
    'user',
    'active',
    NULL,
    NULL,
    'Entrenadora funcional y coordinadora de actividades comunitarias.',
    '965432109',
    NULL
  );

-- ============================================================================
-- 3. Events (18 varied events across all categories, modalities, states & dates)
--    - Relative dates via NOW() / DATE_ADD() / DATE_SUB()
--    - Event #2 has capacity=3 with 3 confirmed registrations (sold-out test)
--    - Events #13, #14, #15 are past published events (reviews & history)
--    - Event #16 is draft, #17 is cancelled, #18 is suspended (V3 moderation)
--    - Lima coordinates included on Lima in_person/hybrid events (V3 map)
-- ============================================================================
INSERT IGNORE INTO events (
  id, organizer_id, category_id, title, description, modality,
  location_address, city, latitude, longitude, online_url,
  start_datetime, end_datetime, capacity, price, currency, cover_image,
  status, cancellation_reason, cancelled_at,
  moderation_reason, moderated_by, moderated_at
) VALUES
  -- [1] Upcoming | Online | Free | Tecnologia
  (
    1, 2, 1,
    'Taller práctico de PHP 8 seguro con PDO',
    'Sesión en vivo orientada a buenas prácticas de seguridad en PHP 8: consultas preparadas con PDO, protección CSRF, prevención de XSS y control de sesiones en entornos locales.',
    'online',
    NULL, NULL, NULL, NULL,
    'https://meet.eventos.local/taller-php8',
    DATE_ADD(NOW(), INTERVAL 3 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 3 DAY), INTERVAL 2 HOUR),
    80, 0.00, 'PEN', 'tecnologia-01.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [2] Upcoming | Hybrid | Paid | Tecnologia | FULL (capacity = 3, 3 active registrations)
  (
    2, 3, 1,
    'Bootcamp de Arquitectura Web y Bases de Datos',
    'Jornada intensiva presencial y por transmisión sobre diseño relacional en InnoDB, bloqueo pesimista con FOR UPDATE y optimización de índices compuestos.',
    'hybrid',
    'Av. Javier Prado Este 476, San Isidro', 'Lima', -12.0977800, -77.0365300,
    'https://meet.eventos.local/arquitectura-web',
    DATE_ADD(NOW(), INTERVAL 5 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 5 DAY), INTERVAL 4 HOUR),
    3, 65.00, 'PEN', 'tecnologia-02.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [3] Upcoming | In-person | Paid | Musica | Has confirmed, refunded & failed payment demo rows
  (
    3, 4, 2,
    'Noche Acústica en Barranco',
    'Concierto íntimo de cantautores peruanos con repertorio acústico de indie folk y música criolla contemporánea en un espacio cultural tradicional.',
    'in_person',
    'Av. Pedro de Osma 301, Barranco', 'Lima', -12.1463900, -77.0205600,
    NULL,
    DATE_ADD(NOW(), INTERVAL 7 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 7 DAY), INTERVAL 3 HOUR),
    60, 45.00, 'PEN', 'musica-01.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [4] Upcoming | In-person | Free | Musica | Admin attends as regular user
  (
    4, 5, 2,
    'Festival de Jazz al Aire Libre',
    'Presentación abierta de agrupaciones limeñas de jazz fusión y ensambles instrumentales para disfrutar en familia en el parque central.',
    'in_person',
    'Parque Kennedy s/n, Miraflores', 'Lima', -12.1219400, -77.0297500,
    NULL,
    DATE_ADD(NOW(), INTERVAL 12 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 12 DAY), INTERVAL 3 HOUR),
    120, 0.00, 'PEN', 'musica-02.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [5] Upcoming | In-person | Paid | Deportes
  (
    5, 2, 3,
    'Carrera 10K Costa Verde',
    'Recorrido recreativo y competitivo de 10 kilómetros por el circuito costero con puntos de hidratación, cronometraje digital y calentamiento guiado.',
    'in_person',
    'Malecón Cisneros 650, Miraflores', 'Lima', -12.1191700, -77.0388900,
    NULL,
    DATE_ADD(NOW(), INTERVAL 9 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 9 DAY), INTERVAL 3 HOUR),
    100, 35.00, 'PEN', 'deportes-01.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [6] Upcoming | Online | Free | Deportes
  (
    6, 6, 3,
    'Sesión Guiada de Yoga y Movilidad Funcional',
    'Rutina matutina en línea enfocada en postura, respiración y estiramientos para personas que trabajan largas horas frente al computador.',
    'online',
    NULL, NULL, NULL, NULL,
    'https://meet.eventos.local/yoga-funcional',
    DATE_ADD(NOW(), INTERVAL 4 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 4 DAY), INTERVAL 90 MINUTE),
    50, 0.00, 'PEN', 'deportes-03.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [7] Upcoming | Hybrid | Free | Educacion
  (
    7, 3, 4,
    'Seminario de Diseño Web Accesible WCAG 2.1',
    'Taller teórico-práctico sobre contraste de color, navegación por teclado, semántica HTML5 y atributos ARIA aplicados a proyectos web reales.',
    'hybrid',
    'Av. Bolívar 1140, Pueblo Libre', 'Lima', -12.0738900, -77.0630600,
    'https://meet.eventos.local/diseno-accesible',
    DATE_ADD(NOW(), INTERVAL 10 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 10 DAY), INTERVAL 2 HOUR),
    40, 0.00, 'PEN', 'educacion-01.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [8] Upcoming | Online | Paid | Educacion | Admin as organizer of own event
  (
    8, 1, 4,
    'Curso Intensivo de SQL y Rendimiento en MySQL',
    'Aprende a analizar planes de ejecución con EXPLAIN, diseñar índices selectivos y evitar cuellos de botella en aplicaciones web transaccionales.',
    'online',
    NULL, NULL, NULL, NULL,
    'https://meet.eventos.local/sql-rendimiento',
    DATE_ADD(NOW(), INTERVAL 15 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 15 DAY), INTERVAL 3 HOUR),
    30, 50.00, 'PEN', 'educacion-02.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [9] Upcoming | In-person | Paid | Arte y Cultura
  (
    9, 4, 5,
    'Recorrido Nocturno de Arte Contemporáneo',
    'Visita guiada por tres salas de arte contemporáneo en el Centro Histórico de Lima con conversatorio junto a los artistas expositores.',
    'in_person',
    'Jr. de la Unión 554, Centro Histórico', 'Lima', -12.0463740, -77.0427930,
    NULL,
    DATE_ADD(NOW(), INTERVAL 14 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 14 DAY), INTERVAL 3 HOUR),
    45, 25.00, 'PEN', 'arte-y-cultura-01.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [10] Upcoming | In-person | Paid | Gastronomia
  (
    10, 5, 6,
    'Cata de Cafés de Especialidad Peruanos',
    'Experiencia sensorial guiada para explorar perfiles de tueste y métodos de extracción artesanal con granos de Chanchamayo, Cajamarca y Puno.',
    'in_person',
    'Av. Primavera 1420, Santiago de Surco', 'Lima', -12.1355600, -76.9911100,
    NULL,
    DATE_ADD(NOW(), INTERVAL 18 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 18 DAY), INTERVAL 3 HOUR),
    25, 80.00, 'PEN', 'gastronomia-01.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [11] Upcoming | Hybrid | Paid | Negocios | Arequipa coordinates
  (
    11, 2, 7,
    'Foro Regional de Emprendimiento Digital',
    'Encuentro empresarial híbrido con paneles sobre modelos de negocio sostenibles, finanzas para pymes y casos de éxito en el sur del país.',
    'hybrid',
    'Calle Santa Catalina 210, Cercado', 'Arequipa', -16.3988900, -71.5350000,
    'https://meet.eventos.local/foro-emprendimiento',
    DATE_ADD(NOW(), INTERVAL 21 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 21 DAY), INTERVAL 4 HOUR),
    60, 120.00, 'PEN', 'negocios-01.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [12] Upcoming | In-person | Free | Otros | NULL cover_image (renders default.jpg)
  (
    12, 6, 8,
    'Feria Comunitaria de Intercambio y Reciclaje',
    'Espacio vecinal abierto para intercambio de libros, ropa en buen estado, acopio de reciclaje electrónico y talleres breves de compostaje urbano.',
    'in_person',
    'Av. La Marina 2150, San Miguel', 'Lima', -12.0772200, -77.0819400,
    NULL,
    DATE_ADD(NOW(), INTERVAL 16 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 16 DAY), INTERVAL 4 HOUR),
    40, 0.00, 'PEN', NULL,
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [13] Past | In-person | Paid | Tecnologia | Checked-in + visible & hidden reviews
  (
    13, 3, 1,
    'Encuentro de Desarrollo Frontend Vanilla',
    'Jornada presencial sobre JavaScript modular, consumo limpio de APIs con fetch y diseño de componentes sin frameworks pesados.',
    'in_person',
    'Av. Brasil 3450, Magdalena del Mar', 'Lima', -12.0916700, -77.0694400,
    NULL,
    DATE_SUB(NOW(), INTERVAL 14 DAY),
    DATE_ADD(DATE_SUB(NOW(), INTERVAL 14 DAY), INTERVAL 3 HOUR),
    35, 40.00, 'PEN', 'tecnologia-03.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [14] Past | In-person | Free | Gastronomia | Checked-in + visible reviews
  (
    14, 4, 6,
    'Ruta Gastronómica de Barranco',
    'Caminata guiada con paradas de degustación de postres tradicionales, café artesanal y cocina urbana en los alrededores del Puente de los Suspiros.',
    'in_person',
    'Jr. Domeyer 180, Barranco', 'Lima', -12.1488900, -77.0222200,
    NULL,
    DATE_SUB(NOW(), INTERVAL 7 DAY),
    DATE_ADD(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 3 HOUR),
    50, 0.00, 'PEN', 'gastronomia-02.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [15] Past | Hybrid | Paid | Arte y Cultura | Cusco coordinates + pending review slot for user 3
  (
    15, 5, 5,
    'Taller de Fotografía Documental Andina',
    'Sesión teórico-práctica de composición, luz natural y narrativa visual documental realizada desde el centro histórico del Cusco con transmisión virtual.',
    'hybrid',
    'Plaza Regocijo 202, Cusco', 'Cusco', -13.5167600, -71.9788000,
    'https://meet.eventos.local/fotografia-andina',
    DATE_SUB(NOW(), INTERVAL 21 DAY),
    DATE_ADD(DATE_SUB(NOW(), INTERVAL 21 DAY), INTERVAL 2 HOUR),
    40, 30.00, 'PEN', 'arte-y-cultura-02.webp',
    'published', NULL, NULL, NULL, NULL, NULL
  ),
  -- [16] Draft | Online | Paid | Negocios | NULL cover_image (default.jpg), 0 registrations
  (
    16, 2, 7,
    'Finanzas Prácticas para Startups Tempranas',
    'Borrador de taller sobre flujo de caja, métricas unitarias y preparación de presupuestos iniciales para emprendimientos tecnológicos.',
    'online',
    NULL, NULL, NULL, NULL,
    'https://meet.eventos.local/finanzas-startups',
    DATE_ADD(NOW(), INTERVAL 28 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 28 DAY), INTERVAL 2 HOUR),
    50, 55.00, 'PEN', NULL,
    'draft', NULL, NULL, NULL, NULL, NULL
  ),
  -- [17] Cancelled | In-person | Paid | Otros | Organizer cancelled with 100% refund
  (
    17, 6, 8,
    'Jornada de Liderazgo y Voluntariado Juvenil',
    'Encuentro presencial orientado a coordinar proyectos sociales de verano junto a organizaciones vecinales de Lima Metropolitana.',
    'in_person',
    'Av. Larco 812, Miraflores', 'Lima', -12.1252800, -77.0258300,
    NULL,
    DATE_ADD(NOW(), INTERVAL 20 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 20 DAY), INTERVAL 3 HOUR),
    30, 30.00, 'PEN', 'otros-01.webp',
    'cancelled',
    'Cambio de disponibilidad del local principal.',
    DATE_SUB(NOW(), INTERVAL 2 DAY),
    NULL, NULL, NULL
  ),
  -- [18] Suspended | In-person | Paid | Educacion | V3 moderation (preserves registrations/payments)
  (
    18, 5, 4,
    'Seminario Avanzado de Gestión Cultural',
    'Programa formativo sobre formulación de proyectos culturales, patrocinios y gestión de espacios independientes.',
    'in_person',
    'Av. Arenales 1737, Lince', 'Lima', -12.0833300, -77.0358300,
    NULL,
    DATE_ADD(NOW(), INTERVAL 25 DAY),
    DATE_ADD(DATE_ADD(NOW(), INTERVAL 25 DAY), INTERVAL 3 HOUR),
    20, 60.00, 'PEN', 'educacion-03.webp',
    'suspended',
    NULL, NULL,
    'Información de ubicación y programa pendiente de verificación por moderación.',
    1,
    DATE_SUB(NOW(), INTERVAL 1 DAY)
  );

-- ============================================================================
-- 4. Registrations (23 rows across free/paid, future/past, confirmed/checked_in/cancelled)
--    - Organizer never registers for own event (RN-01.5)
--    - Event #2 reaches capacity (3/3 confirmed)
--    - Cancelled rows have qr_token = NULL
-- ============================================================================
INSERT IGNORE INTO registrations (
  id, event_id, user_id, status, amount_paid, qr_token,
  checked_in_at, checked_in_by, cancelled_at, registered_at
) VALUES
  -- Event 1 (free, future, organizer=2)
  (1,  1, 3, 'confirmed', 0.00, 'QRT-E01U03A1B2C3D4E5', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)),
  (2,  1, 6, 'confirmed', 0.00, 'QRT-E01U06F6G7H8J9K0', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 1 DAY)),

  -- Event 2 (paid 65.00, future, organizer=3, capacity=3 -> FULL)
  (3,  2, 2, 'confirmed', 65.00, 'QRT-E02U02M1N2P3Q4R5', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 3 DAY)),
  (4,  2, 4, 'confirmed', 65.00, 'QRT-E02U04S6T7U8V9W0', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)),
  (5,  2, 5, 'confirmed', 65.00, 'QRT-E02U05X1Y2Z3A4B5', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 1 DAY)),

  -- Event 3 (paid 45.00, future, organizer=4; includes 1 user cancellation -> refunded)
  (6,  3, 2, 'confirmed',         45.00, 'QRT-E03U02C6D7E8F9G0', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 3 DAY)),
  (7,  3, 3, 'confirmed',         45.00, 'QRT-E03U03H1J2K3L4M5', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)),
  (8,  3, 5, 'cancelled_by_user', 45.00, NULL,                   NULL, NULL, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 4 DAY)),

  -- Event 4 (free, future, organizer=5; admin attends as user)
  (9,  4, 1, 'confirmed', 0.00, 'QRT-E04U01N6P7Q8R9S0', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)),

  -- Event 5 (paid 35.00, future, organizer=2)
  (10, 5, 4, 'confirmed', 35.00, 'QRT-E05U04T1U2V3W4X5', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 3 DAY)),
  (11, 5, 6, 'confirmed', 35.00, 'QRT-E05U06Y6Z7A8B9C0', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 1 DAY)),

  -- Event 7 (free, future, organizer=3; includes 1 free user cancellation)
  (12, 7, 2, 'confirmed',         0.00, 'QRT-E07U02D1E2F3G4H5', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 3 DAY)),
  (13, 7, 5, 'cancelled_by_user', 0.00, NULL,                   NULL, NULL, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 4 DAY)),

  -- Event 9 (paid 25.00, future, organizer=4)
  (14, 9, 5, 'confirmed', 25.00, 'QRT-E09U05J6K7L8M9N0', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)),

  -- Event 13 (paid 40.00, past -14d, organizer=3; 2 checked_in + 1 confirmed)
  (15, 13, 2, 'checked_in', 40.00, 'QRT-E13U02P1Q2R3S4T5', DATE_ADD(DATE_SUB(NOW(), INTERVAL 14 DAY), INTERVAL 15 MINUTE), 3, NULL, DATE_SUB(NOW(), INTERVAL 20 DAY)),
  (16, 13, 4, 'confirmed',  40.00, 'QRT-E13U04U6V7W8X9Y0', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 19 DAY)),
  (17, 13, 6, 'checked_in', 40.00, 'QRT-E13U06Z1A2B3C4D5', DATE_ADD(DATE_SUB(NOW(), INTERVAL 14 DAY), INTERVAL 20 MINUTE), 3, NULL, DATE_SUB(NOW(), INTERVAL 18 DAY)),

  -- Event 14 (free, past -7d, organizer=4; 1 confirmed + 1 checked_in)
  (18, 14, 2, 'confirmed',  0.00, 'QRT-E14U02E6F7G8H9J0', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 12 DAY)),
  (19, 14, 5, 'checked_in', 0.00, 'QRT-E14U05K1L2M3N4P5', DATE_ADD(DATE_SUB(NOW(), INTERVAL 7 DAY), INTERVAL 10 MINUTE), 4, NULL, DATE_SUB(NOW(), INTERVAL 11 DAY)),

  -- Event 15 (paid 30.00, past -21d, organizer=5; 1 checked_in + 1 confirmed)
  (20, 15, 2, 'checked_in', 30.00, 'QRT-E15U02Q6R7S8T9U0', DATE_ADD(DATE_SUB(NOW(), INTERVAL 21 DAY), INTERVAL 10 MINUTE), 5, NULL, DATE_SUB(NOW(), INTERVAL 28 DAY)),
  (21, 15, 3, 'confirmed',  30.00, 'QRT-E15U03V1W2X3Y4Z5', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 25 DAY)),

  -- Event 17 (paid 30.00, cancelled by organizer=6; registration cancelled_by_organizer)
  (22, 17, 3, 'cancelled_by_organizer', 30.00, NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 5 DAY)),

  -- Event 18 (paid 60.00, suspended by admin, organizer=5; registration & payment preserved per RN-08)
  (23, 18, 4, 'confirmed', 60.00, 'QRT-E18U04A6B7C8D9E0', NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 4 DAY));

-- ============================================================================
-- 5. Simulated Payments (17 rows in PEN; no rows for free events)
--    - amount matches registrations.amount_paid and events.price
--    - Includes 1 failed payment with registration_id = NULL (user 6 on Event 3)
--    - Includes 2 refunded payments (user cancellation + organizer cancellation)
-- ============================================================================
INSERT IGNORE INTO payments (
  id, registration_id, event_id, user_id, amount, currency,
  simulated_method, status, reference_code, paid_at, refunded_at, refund_reason
) VALUES
  -- Event 2 (65.00)
  (1,  3,  2, 2, 65.00, 'PEN', 'simulated_transfer', 'completed', 'SIM-E02U02A1B2', DATE_SUB(NOW(), INTERVAL 3 DAY), NULL, NULL),
  (2,  4,  2, 4, 65.00, 'PEN', 'simulated_card',     'completed', 'SIM-E02U04C3D4', DATE_SUB(NOW(), INTERVAL 2 DAY), NULL, NULL),
  (3,  5,  2, 5, 65.00, 'PEN', 'simulated_wallet',   'completed', 'SIM-E02U05E5F6', DATE_SUB(NOW(), INTERVAL 1 DAY), NULL, NULL),

  -- Event 3 (45.00): 2 completed, 1 refunded (user_cancelled), 1 failed (no registration)
  (4,  6,    3, 2, 45.00, 'PEN', 'simulated_card',   'completed', 'SIM-E03U02G7H8',      DATE_SUB(NOW(), INTERVAL 3 DAY), NULL, NULL),
  (5,  7,    3, 3, 45.00, 'PEN', 'simulated_wallet', 'completed', 'SIM-E03U03J9K0',      DATE_SUB(NOW(), INTERVAL 2 DAY), NULL, NULL),
  (6,  8,    3, 5, 45.00, 'PEN', 'simulated_card',   'refunded',  'SIM-E03U05L1M2',      DATE_SUB(NOW(), INTERVAL 4 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY), 'user_cancelled'),
  (7,  NULL, 3, 6, 45.00, 'PEN', 'simulated_card',   'failed',    'SIM-FAIL-E03U06N3P4', NULL, NULL, NULL),

  -- Event 5 (35.00)
  (8,  10, 5, 4, 35.00, 'PEN', 'simulated_wallet',   'completed', 'SIM-E05U04Q5R6', DATE_SUB(NOW(), INTERVAL 3 DAY), NULL, NULL),
  (9,  11, 5, 6, 35.00, 'PEN', 'simulated_transfer', 'completed', 'SIM-E05U06S7T8', DATE_SUB(NOW(), INTERVAL 1 DAY), NULL, NULL),

  -- Event 9 (25.00)
  (10, 14, 9, 5, 25.00, 'PEN', 'simulated_card', 'completed', 'SIM-E09U05U9V0', DATE_SUB(NOW(), INTERVAL 2 DAY), NULL, NULL),

  -- Event 13 (40.00, past)
  (11, 15, 13, 2, 40.00, 'PEN', 'simulated_card',     'completed', 'SIM-E13U02W1X2', DATE_SUB(NOW(), INTERVAL 20 DAY), NULL, NULL),
  (12, 16, 13, 4, 40.00, 'PEN', 'simulated_wallet',   'completed', 'SIM-E13U04Y3Z4', DATE_SUB(NOW(), INTERVAL 19 DAY), NULL, NULL),
  (13, 17, 13, 6, 40.00, 'PEN', 'simulated_transfer', 'completed', 'SIM-E13U06A5B6', DATE_SUB(NOW(), INTERVAL 18 DAY), NULL, NULL),

  -- Event 15 (30.00, past)
  (14, 20, 15, 2, 30.00, 'PEN', 'simulated_card',   'completed', 'SIM-E15U02C7D8', DATE_SUB(NOW(), INTERVAL 28 DAY), NULL, NULL),
  (15, 21, 15, 3, 30.00, 'PEN', 'simulated_wallet', 'completed', 'SIM-E15U03E9F0', DATE_SUB(NOW(), INTERVAL 25 DAY), NULL, NULL),

  -- Event 17 (30.00, cancelled by organizer -> refunded)
  (16, 22, 17, 3, 30.00, 'PEN', 'simulated_transfer', 'refunded', 'SIM-E17U03G1H2', DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), 'event_cancelled'),

  -- Event 18 (60.00, suspended -> completed preserved per RN-08)
  (17, 23, 18, 4, 60.00, 'PEN', 'simulated_card', 'completed', 'SIM-E18U04J3K4', DATE_SUB(NOW(), INTERVAL 4 DAY), NULL, NULL);

-- ============================================================================
-- 6. Favorites (9 saved bookmarks on published events)
-- ============================================================================
INSERT IGNORE INTO favorites (user_id, event_id) VALUES
  (1, 1),
  (2, 3),
  (2, 4),
  (2, 10),
  (3, 1),
  (3, 9),
  (4, 5),
  (5, 11),
  (6, 2);

-- ============================================================================
-- 7. Reviews (6 rows on past published events #13, #14, #15; 5 visible + 1 hidden)
--    - Only non-organizer attendees with confirmed/checked_in status (RN-04)
--    - Review #3 is hidden by admin (V3 RF-34)
-- ============================================================================
INSERT IGNORE INTO reviews (
  id, event_id, user_id, rating, comment, status, moderated_by, moderated_at, created_at
) VALUES
  (
    1, 13, 2, 5,
    'Excelente taller presencial; los ejemplos de fetch y módulos JS estuvieron muy claros.',
    'visible', NULL, NULL, DATE_SUB(NOW(), INTERVAL 13 DAY)
  ),
  (
    2, 13, 4, 4,
    'Muy buen ritmo y material práctico. Solo faltó un poco más de tiempo para preguntas finales.',
    'visible', NULL, NULL, DATE_SUB(NOW(), INTERVAL 13 DAY)
  ),
  (
    3, 13, 6, 1,
    'Comentario promocional externo no relacionado con la actividad del evento.',
    'hidden', 1, DATE_SUB(NOW(), INTERVAL 12 DAY), DATE_SUB(NOW(), INTERVAL 12 DAY)
  ),
  (
    4, 14, 2, 5,
    'Recorrido muy bien organizado y paradas gastronómicas variadas en Barranco.',
    'visible', NULL, NULL, DATE_SUB(NOW(), INTERVAL 6 DAY)
  ),
  (
    5, 14, 5, 4,
    NULL,
    'visible', NULL, NULL, DATE_SUB(NOW(), INTERVAL 6 DAY)
  ),
  (
    6, 15, 2, 5,
    'Gran experiencia híbrida, la transmisión tuvo buen audio y las referencias visuales ayudaron mucho.',
    'visible', NULL, NULL, DATE_SUB(NOW(), INTERVAL 20 DAY)
  );

-- ============================================================================
-- 8. Chat Rooms, Memberships, and Messages (V2 short polling support)
--    - Room #1: mandatory general chat (slug = 'general', room_type = 'general')
--    - Room #2: public room
--    - Room #3: private room with invite_code = 'PRV-7X9K2M'
-- ============================================================================
INSERT IGNORE INTO chat_rooms (
  id, name, slug, description, room_type, event_id, created_by, invite_code, is_active
) VALUES
  (
    1,
    'Chat general',
    'general',
    'Sala abierta para toda la comunidad autenticada de la plataforma.',
    'general',
    NULL,
    NULL,
    NULL,
    1
  ),
  (
    2,
    'Comunidad Tech Lima',
    NULL,
    'Espacio público para compartir charlas, dudas técnicas y novedades de eventos.',
    'public',
    NULL,
    2,
    NULL,
    1
  ),
  (
    3,
    'Organizadores Lima',
    NULL,
    'Sala privada para coordinación logística entre organizadores invitados.',
    'private',
    NULL,
    3,
    'PRV-7X9K2M',
    1
  );

INSERT IGNORE INTO chat_room_members (id, room_id, user_id, role, joined_at) VALUES
  -- Public room #2 members
  (1, 2, 2, 'owner',  DATE_SUB(NOW(), INTERVAL 5 DAY)),
  (2, 2, 3, 'member', DATE_SUB(NOW(), INTERVAL 4 DAY)),
  (3, 2, 5, 'member', DATE_SUB(NOW(), INTERVAL 3 DAY)),

  -- Private room #3 members (invite_code: PRV-7X9K2M)
  (4, 3, 3, 'owner',  DATE_SUB(NOW(), INTERVAL 4 DAY)),
  (5, 3, 2, 'member', DATE_SUB(NOW(), INTERVAL 3 DAY)),
  (6, 3, 4, 'member', DATE_SUB(NOW(), INTERVAL 2 DAY));

INSERT IGNORE INTO chat_messages (id, room_id, user_id, message, created_at) VALUES
  -- General chat (#1)
  (1,  1, 2, '¡Hola a todos! Bienvenidos al chat general de la plataforma de eventos.', DATE_SUB(NOW(), INTERVAL 180 MINUTE)),
  (2,  1, 3, 'Recuerden que el bootcamp híbrido de arquitectura web ya completó sus cupos.', DATE_SUB(NOW(), INTERVAL 150 MINUTE)),
  (3,  1, 4, 'Quedan cupos disponibles para la Noche Acústica en Barranco de la próxima semana.', DATE_SUB(NOW(), INTERVAL 120 MINUTE)),
  (4,  1, 6, 'Genial, nos vemos en la sesión matutina de yoga funcional en línea.', DATE_SUB(NOW(), INTERVAL 90 MINUTE)),

  -- Public room (#2)
  (5,  2, 2, '¿Quiénes se conectan al taller de PHP 8 seguro con PDO?', DATE_SUB(NOW(), INTERVAL 80 MINUTE)),
  (6,  2, 3, 'Yo estaré conectado para responder dudas sobre consultas preparadas y transacciones.', DATE_SUB(NOW(), INTERVAL 65 MINUTE)),
  (7,  2, 5, 'Excelente, también compartiré el enlace del seminario accesible con el equipo.', DATE_SUB(NOW(), INTERVAL 50 MINUTE)),

  -- Private room (#3)
  (8,  3, 3, 'Equipo, confirmemos horarios de apertura y validación QR para los eventos de la semana.', DATE_SUB(NOW(), INTERVAL 40 MINUTE)),
  (9,  3, 2, 'Listo por mi lado, el ingreso para el bootcamp en San Isidro inicia 20 minutos antes.', DATE_SUB(NOW(), INTERVAL 25 MINUTE)),
  (10, 3, 4, 'Perfecto, en Barranco tendremos el código QR y lista de respaldo en recepción.', DATE_SUB(NOW(), INTERVAL 10 MINUTE));

-- ============================================================================
-- 9. [V3] Optional sample in-app notifications ([SUPUESTO] for RF-31 testing)
-- ============================================================================
INSERT IGNORE INTO notifications (
  id, user_id, type, title, body, reference_type, reference_id, is_read, read_at, created_at
) VALUES
  (
    1, 2, 'registration_confirmed',
    'Inscripción confirmada',
    'Tu inscripción al evento «Noche Acústica en Barranco» quedó confirmada.',
    'registration', 6, 0, NULL, DATE_SUB(NOW(), INTERVAL 3 DAY)
  ),
  (
    2, 4, 'new_attendee',
    'Nuevo asistente inscrito',
    'Carlos Mendoza Paredes se inscribió en «Noche Acústica en Barranco».',
    'event', 3, 0, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)
  ),
  (
    3, 3, 'event_cancelled',
    'Evento cancelado por el organizador',
    '«Jornada de Liderazgo y Voluntariado Juvenil» fue cancelado. Se registró el reembolso simulado del 100 %.',
    'event', 17, 1, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY)
  ),
  (
    4, 5, 'event_moderated',
    'Evento suspendido por moderación',
    'Tu evento «Seminario Avanzado de Gestión Cultural» fue suspendido temporalmente para verificación.',
    'event', 18, 0, NULL, DATE_SUB(NOW(), INTERVAL 1 DAY)
  );

COMMIT;
