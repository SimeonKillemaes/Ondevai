-- OndeVai demo data (SPEC.md §5). Re-runnable: deletes all data first.
-- Run with: php bin/db.php seed   (or reset, which also recreates the tables)
--
-- All demo users log in with the password: ondevai
-- Dates are relative to the moment of seeding, so open requests are never already expired.

TRUNCATE points_ledger, ratings, till_transactions, assignments,
    request_groups, request_stores, request_items, requests,
    group_members, user_groups, users, stores RESTART IDENTITY CASCADE;

-- Stores: addresses and coordinates from OpenStreetMap Nominatim (bin/geocode-stores.php)
INSERT INTO stores (id, name, format, address, postcode, latitude, longitude) VALUES
    (1, 'Continente Matosinhos', 'hipermercado', 'Rua João Mendonça 505, Senhora da Hora (Matosinhos)', '4464-503', 41.182454, -8.658003),
    (2, 'Continente Bom Dia Porto Mota Pinto', 'bom_dia', 'Rua do Professor Mota Pinto, Porto', '4100-289', 41.167636, -8.654746),
    (3, 'Continente Bom Dia Cufra (Av. da Boavista)', 'bom_dia', 'Avenida da Boavista 2528, Porto', '4100-119', 41.162302, -8.653316),
    (4, 'Continente Bom Dia Via Rápida', 'bom_dia', 'Via de Cintura Interna, Porto', '4150-004', 41.155395, -8.645813);

-- Users: fixed coordinates (no geocoding during seeding). Password hash of "ondevai".
INSERT INTO users (id, name, email, password_hash, address, postcode, latitude, longitude, home_store_id, card_number, phone, created_at) VALUES
    (1, 'Fernanda Costa', 'fernanda@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Rua Brito Capelo 210, 2.º esq., Matosinhos', '4450-068', 41.184100, -8.690300, 1, NULL, NULL, now() - interval '40 days'),
    (2, 'Inês Almeida', 'ines@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Rua Brito Capelo 210, 4.º dto., Matosinhos', '4450-068', 41.184100, -8.690300, 1, '2720004815162', '+351912345678', now() - interval '35 days'),
    (3, 'Rui Teixeira', 'rui@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Rua do Passeio Alegre 520, Porto', '4150-573', 41.149200, -8.674800, 3, '2720002342108', '+351936111222', now() - interval '30 days'),
    (4, 'Marta Sousa', 'marta@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Avenida da Boavista 1180, Porto', '4100-112', 41.159300, -8.639000, 4, NULL, NULL, now() - interval '25 days');

-- Groups
INSERT INTO user_groups (id, name, type, invite_code, created_by, created_at) VALUES
    (1, 'My building, Rua Brito Capelo', 'private', 'bc7Kq2xRb9Lm', 1, now() - interval '30 days'),
    (2, 'Matosinhos Runners', 'public', 'mr4mW8tZc2Pv', 2, now() - interval '28 days'),
    (3, 'Leça da Palmeira Parents', 'public', 'lp7Hn3sQd5Kx', 3, now() - interval '25 days');

INSERT INTO group_members (group_id, user_id, role, joined_at) VALUES
    (1, 1, 'admin',  now() - interval '30 days'),
    (1, 2, 'member', now() - interval '29 days'),
    (2, 2, 'admin',  now() - interval '28 days'),
    (2, 3, 'member', now() - interval '20 days'),
    (2, 1, 'member', now() - interval '15 days'),
    (3, 3, 'admin',  now() - interval '25 days'),
    (3, 2, 'member', now() - interval '18 days');

-- Requests
--   1 open,     Fernanda, only for her building group
--   2 open,     Marta, visible to everyone
--   3 accepted, Rui, accepted by Inês
--   4 closed,   Fernanda, helped by Inês, till-verified, points and ratings
--   5 open,     Rui, visible to everyone (Matosinhos or Cufra)
--   6 open,     Marta, visible to everyone, no estimate (Matosinhos or Mota Pinto)
--   7 open,     Rui, only for the Matosinhos Runners group (Inês is a member, Marta is not)
--   8 delivered, Fernanda, helped by Inês, till-verified: ready to be confirmed and closed in the demo
--   9–14 closed, older deliveries by Inês for Rui and Marta (6–12 weeks ago), so she has a points history
INSERT INTO requests (id, requester_id, status, visible_to_all, deadline, estimated_total, request_code, cancel_reason, created_at) VALUES
    (1, 1, 'open',     false, now() + interval '2 days',  18.50, 'FRN4K2QA', NULL, now() - interval '3 hours'),
    (2, 4, 'open',     true,  now() + interval '1 day',   NULL,  'MRT7H3ZB', NULL, now() - interval '5 hours'),
    (3, 3, 'accepted', true,  now() + interval '20 hours', 32.00, 'RUI9P5XC', NULL, now() - interval '1 day'),
    (4, 1, 'closed',   false, now() - interval '4 days',  22.00, 'FRN2M8WD', NULL, now() - interval '6 days'),
    (5, 3, 'open',     true,  now() + interval '30 hours', 15.00, 'RUI3T7KM', NULL, now() - interval '2 hours'),
    (6, 4, 'open',     true,  now() + interval '3 days',   NULL,  'MRT5W2HN', NULL, now() - interval '1 hour'),
    (7, 3, 'open',     false, now() + interval '2 days',   9.00,  'RUN6Q8XB', NULL, now() - interval '30 minutes'),
    (8, 1, 'delivered', false, now() + interval '1 day',   15.00, 'FRN8D3LV', NULL, now() - interval '5 hours'),
    (9, 3, 'closed', true, now() - interval '84 days', 17.50, 'HSTAUGA2', NULL, now() - interval '85 days 6 hours'),
    (10, 4, 'closed', true, now() - interval '77 days', 20.00, 'HSTAUGB3', NULL, now() - interval '78 days 6 hours'),
    (11, 3, 'closed', true, now() - interval '63 days', 16.00, 'HSTAUGC4', NULL, now() - interval '64 days 6 hours'),
    (12, 4, 'closed', true, now() - interval '56 days', 30.00, 'HSTSEPD5', NULL, now() - interval '57 days 6 hours'),
    (13, 3, 'closed', true, now() - interval '49 days', 13.00, 'HSTSEPE6', NULL, now() - interval '50 days 6 hours'),
    (14, 4, 'closed', true, now() - interval '42 days', 18.00, 'HSTSEPF7', NULL, now() - interval '43 days 6 hours');

-- brand NULL = any brand is fine (rule is then always other_brand_ok)
INSERT INTO request_items (request_id, position, product, brand, quantity, rule, outcome) VALUES
    (1, 1, 'Leite meio-gordo 1 L', 'Mimosa', 6, 'other_brand_ok', 'pending'),
    (1, 2, 'Pão de forma integral', 'Bimbo', 1, 'only_this_brand', 'pending'),
    (1, 3, 'Bananas da Madeira (1 kg)', NULL, 1, 'other_brand_ok', 'pending'),
    (1, 4, 'Café Lote Chávena 250 g', 'Delta', 1, 'only_this_brand', 'pending'),
    (2, 1, 'Água 1,5 L (pack de 6)', 'Luso', 2, 'other_brand_ok', 'pending'),
    (2, 2, 'Arroz carolino 1 kg', NULL, 1, 'other_brand_ok', 'pending'),
    (2, 3, 'Azeite virgem extra 750 ml', 'Gallo', 1, 'only_this_brand', 'pending'),
    (3, 1, 'Detergente da loiça', 'Fairy', 1, 'other_brand_ok', 'pending'),
    (3, 2, 'Fraldas tamanho 4', 'Dodot', 1, 'only_this_brand', 'pending'),
    (3, 3, 'Iogurtes naturais (pack de 4)', NULL, 2, 'other_brand_ok', 'pending'),
    (4, 1, 'Frango inteiro', NULL, 1, 'other_brand_ok', 'bought'),
    (4, 2, 'Batatas fritas', 'Lay''s', 1, 'other_brand_ok', 'alternative'),
    (4, 3, 'Queijo flamengo fatiado', 'Limiano', 1, 'only_this_brand', 'bought'),
    (4, 4, 'Laranjas (1 kg)', NULL, 2, 'other_brand_ok', 'skipped'),
    (5, 1, 'Pão de forma', NULL, 1, 'other_brand_ok', 'pending'),
    (5, 2, 'Manteiga com sal 250 g', 'Mimosa', 1, 'other_brand_ok', 'pending'),
    (5, 3, 'Ovos (dúzia)', NULL, 1, 'other_brand_ok', 'pending'),
    (6, 1, 'Comida para gato 1,5 kg', 'Friskies', 1, 'only_this_brand', 'pending'),
    (6, 2, 'Areia para gato', NULL, 1, 'other_brand_ok', 'pending'),
    (7, 1, 'Água 1,5 L (pack de 6)', 'Luso', 2, 'other_brand_ok', 'pending'),
    (7, 2, 'Bananas', NULL, 1, 'other_brand_ok', 'pending'),
    (8, 1, 'Iogurtes gregos (pack de 4)', 'Oikos', 1, 'other_brand_ok', 'bought'),
    (8, 2, 'Maçãs (1 kg)', NULL, 1, 'other_brand_ok', 'bought'),
    (9, 1, 'Leite meio-gordo 1 L', 'Mimosa', 6, 'other_brand_ok', 'bought'),
    (9, 2, 'Pão de forma integral', NULL, 1, 'other_brand_ok', 'bought'),
    (9, 3, 'Bananas da Madeira (1 kg)', NULL, 1, 'other_brand_ok', 'bought'),
    (9, 4, 'Iogurtes naturais (pack de 4)', 'Danone', 2, 'other_brand_ok', 'alternative'),
    (10, 1, 'Comida para gato 1,5 kg', 'Friskies', 1, 'only_this_brand', 'bought'),
    (10, 2, 'Areia para gato 5 kg', NULL, 1, 'other_brand_ok', 'bought'),
    (10, 3, 'Atum em lata (pack de 3)', 'Bom Petisco', 2, 'other_brand_ok', 'alternative'),
    (10, 4, 'Arroz carolino 1 kg', NULL, 1, 'other_brand_ok', 'bought'),
    (11, 1, 'Café moído 250 g', 'Delta', 1, 'only_this_brand', 'bought'),
    (11, 2, 'Açúcar branco 1 kg', NULL, 1, 'other_brand_ok', 'bought'),
    (11, 3, 'Bolachas Maria', 'Cuétara', 2, 'other_brand_ok', 'bought'),
    (11, 4, 'Laranjas (1 kg)', NULL, 2, 'other_brand_ok', 'skipped'),
    (12, 1, 'Detergente roupa 40 doses', 'Skip', 1, 'other_brand_ok', 'alternative'),
    (12, 2, 'Amaciador 1 L', NULL, 1, 'other_brand_ok', 'bought'),
    (12, 3, 'Papel higiénico (12 rolos)', 'Renova', 1, 'other_brand_ok', 'bought'),
    (12, 4, 'Lixívia 2 L', NULL, 1, 'other_brand_ok', 'bought'),
    (12, 5, 'Esponjas (pack de 3)', NULL, 1, 'other_brand_ok', 'bought'),
    (13, 1, 'Ovos (dúzia)', NULL, 1, 'other_brand_ok', 'bought'),
    (13, 2, 'Manteiga com sal 250 g', 'Mimosa', 1, 'other_brand_ok', 'bought'),
    (13, 3, 'Queijo flamengo fatiado', 'Limiano', 1, 'only_this_brand', 'skipped'),
    (13, 4, 'Fiambre fatiado 200 g', NULL, 1, 'other_brand_ok', 'bought'),
    (14, 1, 'Azeite virgem extra 750 ml', 'Gallo', 1, 'only_this_brand', 'bought'),
    (14, 2, 'Esparguete 500 g', NULL, 2, 'other_brand_ok', 'bought'),
    (14, 3, 'Polpa de tomate', 'Guloso', 2, 'other_brand_ok', 'bought'),
    (14, 4, 'Cebolas (1 kg)', NULL, 1, 'other_brand_ok', 'bought'),
    (14, 5, 'Alho (rede)', NULL, 1, 'other_brand_ok', 'bought');

INSERT INTO request_stores (request_id, store_id) VALUES
    (1, 1), (1, 2),
    (2, 3), (2, 4),
    (3, 1), (3, 3),
    (4, 1),
    (5, 1), (5, 3),
    (6, 1), (6, 2),
    (7, 1),
    (8, 1),
    (9, 1), (10, 1), (11, 3), (12, 2), (13, 1), (14, 1);

INSERT INTO request_groups (request_id, group_id) VALUES
    (1, 1),
    (3, 2),
    (4, 1),
    (7, 2),
    (8, 1);

INSERT INTO assignments (id, request_id, helper_id, accepted_at, amount, amount_verified, delivered_at, requester_confirmed_at, helper_confirmed_at, points_result) VALUES
    (1, 3, 2, now() - interval '2 hours', NULL, false, NULL, NULL, NULL, NULL),
    (2, 4, 2, now() - interval '5 days', 23.47, true,
        now() - interval '4 days 20 hours', now() - interval '4 days 19 hours', now() - interval '4 days 18 hours', 'credited'),
    (3, 8, 2, now() - interval '4 hours', 14.20, true, now() - interval '30 minutes', NULL, NULL, NULL),
    (4, 9, 2, now() - interval '85 days 5 hours', 18.40, true, now() - interval '85 days 2 hours', now() - interval '85 days 1 hour', now() - interval '85 days', 'credited'),
    (5, 10, 2, now() - interval '78 days 5 hours', 22.10, true, now() - interval '78 days 2 hours', now() - interval '78 days 1 hour', now() - interval '78 days', 'credited'),
    (6, 11, 2, now() - interval '64 days 5 hours', 15.75, true, now() - interval '64 days 2 hours', now() - interval '64 days 1 hour', now() - interval '64 days', 'credited'),
    (7, 12, 2, now() - interval '57 days 5 hours', 31.20, true, now() - interval '57 days 2 hours', now() - interval '57 days 1 hour', now() - interval '57 days', 'credited'),
    (8, 13, 2, now() - interval '50 days 5 hours', 12.60, true, now() - interval '50 days 2 hours', now() - interval '50 days 1 hour', now() - interval '50 days', 'credited'),
    (9, 14, 2, now() - interval '43 days 5 hours', 19.90, true, now() - interval '43 days 2 hours', now() - interval '43 days 1 hour', now() - interval '43 days', 'credited');

INSERT INTO till_transactions (id, request_id, store_id, card_number, amount, paid_at) VALUES
    (1, 4, 1, '2720004815162', 23.47, now() - interval '4 days 22 hours'),
    (2, 8, 1, '2720004815162', 14.20, now() - interval '1 hour'),
    (3, 9, 1, '2720004815162', 18.40, now() - interval '85 days 3 hours'),
    (4, 10, 1, '2720004815162', 22.10, now() - interval '78 days 3 hours'),
    (5, 11, 3, '2720004815162', 15.75, now() - interval '64 days 3 hours'),
    (6, 12, 2, '2720004815162', 31.20, now() - interval '57 days 3 hours'),
    (7, 13, 1, '2720004815162', 12.60, now() - interval '50 days 3 hours'),
    (8, 14, 1, '2720004815162', 19.90, now() - interval '43 days 3 hours');

-- Inês: +100 for each delivery, and 500 points used as discount at Continente Matosinhos (simulated): balance 200
INSERT INTO points_ledger (id, user_id, kind, request_id, store_id, points, created_at) VALUES
    (1, 2, 'delivery', 4, NULL, 100, now() - interval '4 days 18 hours'),
    (2, 2, 'delivery', 9, NULL, 100, now() - interval '85 days'),
    (3, 2, 'delivery', 10, NULL, 100, now() - interval '78 days'),
    (4, 2, 'delivery', 11, NULL, 100, now() - interval '64 days'),
    (5, 2, 'delivery', 12, NULL, 100, now() - interval '57 days'),
    (6, 2, 'delivery', 13, NULL, 100, now() - interval '50 days'),
    (7, 2, 'delivery', 14, NULL, 100, now() - interval '43 days'),
    (8, 2, 'discount_used', NULL, 1, -500, now() - interval '36 days');

INSERT INTO ratings (id, request_id, from_user_id, to_user_id, stars, comment, created_at) VALUES
    (1, 4, 1, 2, 5, 'Muito simpática, trouxe tudo direitinho. Obrigada!', now() - interval '4 days 17 hours'),
    (2, 4, 2, 1, 5, NULL, now() - interval '4 days 16 hours');

-- Explicit ids were used above, so move each id counter past them.
SELECT setval(pg_get_serial_sequence('stores', 'id'), (SELECT max(id) FROM stores));
SELECT setval(pg_get_serial_sequence('users', 'id'), (SELECT max(id) FROM users));
SELECT setval(pg_get_serial_sequence('user_groups', 'id'), (SELECT max(id) FROM user_groups));
SELECT setval(pg_get_serial_sequence('requests', 'id'), (SELECT max(id) FROM requests));
SELECT setval(pg_get_serial_sequence('request_items', 'id'), (SELECT max(id) FROM request_items));
SELECT setval(pg_get_serial_sequence('assignments', 'id'), (SELECT max(id) FROM assignments));
SELECT setval(pg_get_serial_sequence('till_transactions', 'id'), (SELECT max(id) FROM till_transactions));
SELECT setval(pg_get_serial_sequence('points_ledger', 'id'), (SELECT max(id) FROM points_ledger));
SELECT setval(pg_get_serial_sequence('ratings', 'id'), (SELECT max(id) FROM ratings));
