-- OndeVai demo data (SPEC.md §5). Re-runnable: deletes all data first.
-- Run with: php bin/db.php seed   (or reset, which also recreates the tables)
--
-- All demo users log in with the password: ondevai
-- Dates are relative to the moment of seeding, so open requests are never already expired.

TRUNCATE request_receipt_checks, guest_session_requests, guest_sessions, receipt_match_lines, receipt_matches, api_calls, distill_connect_codes, distill_connections, points_ledger, ratings, till_transactions, assignments,
    request_groups, request_stores, request_items, requests,
    group_members, user_groups, users, stores RESTART IDENTITY CASCADE;

-- Stores: addresses and coordinates from OpenStreetMap Nominatim (bin/geocode-stores.php)
INSERT INTO stores (id, name, format, address, postcode, latitude, longitude) VALUES
    (1, 'Continente Matosinhos', 'hipermercado', 'Rua João Mendonça 505, Senhora da Hora (Matosinhos)', '4464-503', 41.182454, -8.658003),
    (2, 'Continente Bom Dia Porto Mota Pinto', 'bom_dia', 'Rua do Professor Mota Pinto, Porto', '4100-289', 41.167636, -8.654746),
    (3, 'Continente Bom Dia Cufra (Av. da Boavista)', 'bom_dia', 'Avenida da Boavista 2528, Porto', '4100-119', 41.162302, -8.653316),
    (4, 'Continente Bom Dia Via Rápida', 'bom_dia', 'Via de Cintura Interna, Porto', '4150-004', 41.155395, -8.645813),
    (5, 'Continente Antas', 'hipermercado', 'Via Futebol Clube do Porto, Porto', '4350-415', 41.163104, -8.583732),
    (6, 'Continente Gaia Jardim (Arrábida)', 'hipermercado', 'Avenida dos Escultores 119, Vila Nova de Gaia', '4404-504', 41.137790, -8.637485),
    (7, 'Continente Bom Dia Foz', 'bom_dia', 'Rua João de Barros 265, Porto', '4150-414', 41.155004, -8.663713),
    (8, 'Continente Bom Dia Campo 24 de Agosto', 'bom_dia', 'Rua de Fernandes Tomás, Porto', '4000-208', 41.148943, -8.599932);

-- Users: fixed coordinates (no geocoding during seeding). Password hash of "ondevai".
INSERT INTO users (id, name, email, password_hash, address, postcode, latitude, longitude, home_store_id, card_number, phone, created_at) VALUES
    (1, 'Fernanda Costa', 'fernanda@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Rua Brito Capelo 210, 2.º esq., Matosinhos', '4450-068', 41.184100, -8.690300, 1, NULL, NULL, now() - interval '40 days'),
    (2, 'Inês Almeida', 'ines@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Rua Brito Capelo 210, 4.º dto., Matosinhos', '4450-068', 41.184100, -8.690300, 1, '2720004815162', '+351912345678', now() - interval '35 days'),
    (3, 'Rui Teixeira', 'rui@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Rua do Passeio Alegre 520, Porto', '4150-573', 41.149200, -8.674800, 3, '2720002342108', '+351936111222', now() - interval '30 days'),
    (4, 'Marta Sousa', 'marta@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Avenida da Boavista 1180, Porto', '4100-112', 41.159300, -8.639000, 4, NULL, NULL, now() - interval '25 days'),
    (5, 'Tiago Ferreira', 'tiago@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Rua de Costa Cabral 1500, Porto', '4200-215', 41.171200, -8.596700, 5, '2720007719034', '+351917000111', now() - interval '60 days'),
    (6, 'Sofia Martins', 'sofia@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Rua Cândido dos Reis 400, Vila Nova de Gaia', '4400-075', 41.131500, -8.612000, 6, NULL, NULL, now() - interval '50 days'),
    (7, 'Pedro Oliveira', 'pedro@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Rua de Gondarém 800, Porto', '4150-375', 41.161000, -8.678000, 7, '2720005566778', '+351938222333', now() - interval '45 days'),
    (8, 'Ana Rodrigues', 'ana@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Rua do Heroísmo 220, Porto', '4300-256', 41.145600, -8.596000, 8, NULL, NULL, now() - interval '42 days'),
    (9, 'Carlos Mendes', 'carlos@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Rua Roberto Ivens 640, Matosinhos', '4450-249', 41.183000, -8.687000, 1, '2720008899001', '+351915444555', now() - interval '20 days'),
    (10, 'João Pereira', 'joao@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Rua Conceição Fernandes 300, Vila Nova de Gaia', '4430-062', 41.129000, -8.615000, 6, '2720003344556', '+351913777888', now() - interval '55 days'),
    (11, 'Joana Lima', 'joana@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Rua do Molhe 120, Porto', '4150-500', 41.153000, -8.675000, 7, NULL, NULL, now() - interval '48 days'),
    (12, 'Miguel Santos', 'miguel@example.com', '$2y$10$5tp2jJAhkC6npHysdoMFOuclzJSq6wxS3cwj8oDB.FeDWVTz10uUO',
        'Avenida Fernão de Magalhães 1800, Porto', '4350-158', 41.160000, -8.590000, 5, '2720006677889', '+351926555666', now() - interval '58 days');

-- Groups
INSERT INTO user_groups (id, name, type, invite_code, created_by, created_at) VALUES
    (1, 'My building, Rua Brito Capelo', 'private', 'bc7Kq2xRb9Lm', 1, now() - interval '30 days'),
    (2, 'Matosinhos Runners', 'public', 'mr4mW8tZc2Pv', 2, now() - interval '28 days'),
    (3, 'Leça da Palmeira Parents', 'public', 'lp7Hn3sQd5Kx', 3, now() - interval '25 days'),
    (4, 'Foz do Douro Neighbours', 'public', 'fz4Kp8Wq2Nrt', 7, now() - interval '40 days'),
    (5, 'Rua do Heroísmo 220', 'private', 'hr7Tm3Xc9Bvw', 8, now() - interval '38 days'),
    (6, 'Gaia Families', 'public', 'gf5Qn2Lh8Zpd', 6, now() - interval '45 days'),
    (7, 'Antas Football Friends', 'public', 'af3Rk6Ws7Mjy', 12, now() - interval '50 days');

INSERT INTO group_members (group_id, user_id, role, joined_at) VALUES
    (1, 1, 'admin',  now() - interval '30 days'),
    (1, 2, 'member', now() - interval '29 days'),
    (2, 2, 'admin',  now() - interval '28 days'),
    (2, 3, 'member', now() - interval '20 days'),
    (2, 1, 'member', now() - interval '15 days'),
    (3, 3, 'admin',  now() - interval '25 days'),
    (3, 2, 'member', now() - interval '18 days'),
    (4, 7, 'admin',  now() - interval '40 days'),
    (4, 11, 'member', now() - interval '30 days'),
    (4, 8, 'member', now() - interval '20 days'),
    (4, 9, 'member', now() - interval '18 days'),
    (5, 8, 'admin',  now() - interval '38 days'),
    (5, 5, 'member', now() - interval '35 days'),
    (6, 6, 'admin',  now() - interval '45 days'),
    (6, 10, 'member', now() - interval '40 days'),
    (6, 5, 'member', now() - interval '12 days'),
    (7, 12, 'admin',  now() - interval '50 days'),
    (7, 5, 'member', now() - interval '44 days'),
    (7, 7, 'member', now() - interval '30 days'),
    (7, 9, 'member', now() - interval '10 days');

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
--  15–22 open, visible to everyone, from the newer neighbours (Carlos, Tiago, Sofia, Pedro, Ana) at the other stores
--  23–24 closed, Ana ← Pedro and Sofia ← Tiago, confirmed by Continente (simulated), points and ratings
--  25–31 open in the newer groups (25, 26, 28, 29, 30 group only; 27 and 31 also for everyone)
--  32    accepted, Joana ← Pedro (Foz do Douro Neighbours)
--  33    closed, João ← Sofia (Gaia Families): Sofia has no card, so not verified and no points; rated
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
    (14, 4, 'closed', true, now() - interval '42 days', 18.00, 'HSTSEPF7', NULL, now() - interval '43 days 6 hours'),
    (15, 9, 'open', true, now() + interval '26 hours', 22.00, 'CRL5M7QA', NULL, now() - interval '40 minutes'),
    (16, 5, 'open', true, now() + interval '2 days', 35.00, 'TGA3K8WB', NULL, now() - interval '3 hours'),
    (17, 6, 'open', true, now() + interval '20 hours', 12.50, 'SFA6H2ZD', NULL, now() - interval '1 hour'),
    (18, 7, 'open', true, now() + interval '3 days', NULL, 'PDR4N9XE', NULL, now() - interval '5 hours'),
    (19, 8, 'open', true, now() + interval '30 hours', 27.80, 'ANA7T3KF', NULL, now() - interval '2 hours'),
    (20, 5, 'open', true, now() + interval '4 days', 14.00, 'TGA8W5RH', NULL, now() - interval '20 minutes'),
    (21, 6, 'open', true, now() + interval '2 days 6 hours', 19.00, 'SFA2Q6MJ', NULL, now() - interval '6 hours'),
    (22, 7, 'open', true, now() + interval '28 hours', 11.00, 'PDR9B4LN', NULL, now() - interval '90 minutes'),
    (23, 8, 'closed', true, now() - interval '9 days', 20.00, 'ANA3C8VP', NULL, now() - interval '11 days'),
    (24, 6, 'closed', true, now() - interval '16 days', 25.00, 'SFA5J7GT', NULL, now() - interval '18 days'),
    (25, 10, 'open', false, now() + interval '2 days', 16.00, 'JPA4M8QB', NULL, now() - interval '50 minutes'),
    (26, 11, 'open', false, now() + interval '30 hours', 9.50, 'JNA6T2WK', NULL, now() - interval '2 hours'),
    (27, 12, 'open', true, now() + interval '3 days', 24.00, 'MGL3H7RX', NULL, now() - interval '4 hours'),
    (28, 8, 'open', false, now() + interval '20 hours', 13.20, 'ANA5W9PZ', NULL, now() - interval '30 minutes'),
    (29, 9, 'open', false, now() + interval '2 days 4 hours', NULL, 'CRL8B3NV', NULL, now() - interval '3 hours'),
    (30, 5, 'open', false, now() + interval '36 hours', 31.00, 'TGA6R2HM', NULL, now() - interval '5 hours'),
    (31, 6, 'open', true, now() + interval '4 days', 18.40, 'SFA9K4XQ', NULL, now() - interval '15 minutes'),
    (32, 11, 'accepted', false, now() + interval '22 hours', 21.00, 'JNA2P7EF', NULL, now() - interval '6 hours'),
    (33, 10, 'closed', false, now() - interval '6 days', 15.00, 'JPA7X3CD', NULL, now() - interval '8 days');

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
    (14, 5, 'Alho (rede)', NULL, 1, 'other_brand_ok', 'bought'),
    (15, 1, 'Peito de frango (1 kg)', NULL, 1, 'other_brand_ok', 'pending'),
    (15, 2, 'Arroz basmati 1 kg', 'Cigala', 1, 'other_brand_ok', 'pending'),
    (15, 3, 'Brócolos', NULL, 2, 'other_brand_ok', 'pending'),
    (16, 1, 'Cerveja (pack de 6)', 'Super Bock', 2, 'only_this_brand', 'pending'),
    (16, 2, 'Batatas fritas', 'Lay''s', 2, 'other_brand_ok', 'pending'),
    (16, 3, 'Carvão vegetal 3 kg', NULL, 1, 'other_brand_ok', 'pending'),
    (16, 4, 'Febras de porco (1 kg)', NULL, 1, 'other_brand_ok', 'pending'),
    (17, 1, 'Fraldas tamanho 3', 'Dodot', 1, 'only_this_brand', 'pending'),
    (17, 2, 'Toalhitas', NULL, 2, 'other_brand_ok', 'pending'),
    (18, 1, 'Pão de mistura', NULL, 1, 'other_brand_ok', 'pending'),
    (18, 2, 'Queijo da Serra (fatia)', NULL, 1, 'other_brand_ok', 'pending'),
    (18, 3, 'Vinho tinto Douro', 'Esporão', 1, 'other_brand_ok', 'pending'),
    (19, 1, 'Bacalhau demolhado 1 kg', NULL, 1, 'other_brand_ok', 'pending'),
    (19, 2, 'Grão-de-bico (lata)', 'Compal', 2, 'other_brand_ok', 'pending'),
    (19, 3, 'Azeite virgem extra 750 ml', 'Gallo', 1, 'only_this_brand', 'pending'),
    (19, 4, 'Cebolas (1 kg)', NULL, 1, 'other_brand_ok', 'pending'),
    (19, 5, 'Ovos (dúzia)', NULL, 1, 'other_brand_ok', 'pending'),
    (20, 1, 'Leite sem lactose 1 L', 'Mimosa', 6, 'other_brand_ok', 'pending'),
    (20, 2, 'Cereais', 'Chocapic', 1, 'only_this_brand', 'pending'),
    (21, 1, 'Iogurtes líquidos (pack de 6)', 'Danone', 1, 'other_brand_ok', 'pending'),
    (21, 2, 'Maçãs (1 kg)', NULL, 2, 'other_brand_ok', 'pending'),
    (21, 3, 'Sumo de laranja 1 L', 'Compal', 2, 'other_brand_ok', 'pending'),
    (22, 1, 'Café em cápsulas (10)', 'Delta Q', 2, 'only_this_brand', 'pending'),
    (22, 2, 'Bolachas Maria', NULL, 1, 'other_brand_ok', 'pending'),
    (23, 1, 'Detergente roupa 40 doses', 'Skip', 1, 'other_brand_ok', 'bought'),
    (23, 2, 'Papel de cozinha (4 rolos)', NULL, 1, 'other_brand_ok', 'bought'),
    (23, 3, 'Esparguete 500 g', 'Milaneza', 2, 'other_brand_ok', 'alternative'),
    (24, 1, 'Fraldas tamanho 3', 'Dodot', 1, 'only_this_brand', 'bought'),
    (24, 2, 'Leite em pó', 'Aptamil', 1, 'only_this_brand', 'bought'),
    (24, 3, 'Bananas (1 kg)', NULL, 1, 'other_brand_ok', 'bought'),
    (25, 1, 'Pão de forma', 'Panrico', 1, 'other_brand_ok', 'pending'),
    (25, 2, 'Fiambre fatiado 200 g', NULL, 1, 'other_brand_ok', 'pending'),
    (25, 3, 'Leite meio-gordo 1 L', 'Mimosa', 4, 'other_brand_ok', 'pending'),
    (26, 1, 'Ovos (dúzia)', NULL, 1, 'other_brand_ok', 'pending'),
    (26, 2, 'Manteiga com sal 250 g', 'Mimosa', 1, 'only_this_brand', 'pending'),
    (27, 1, 'Água 1,5 L (pack de 6)', 'Luso', 2, 'other_brand_ok', 'pending'),
    (27, 2, 'Bananas (1 kg)', NULL, 2, 'other_brand_ok', 'pending'),
    (27, 3, 'Barras de cereais (pack de 6)', 'Nestlé', 1, 'other_brand_ok', 'pending'),
    (27, 4, 'Bebida isotónica 0,5 L', 'Gatorade', 4, 'other_brand_ok', 'pending'),
    (28, 1, 'Detergente da loiça', 'Fairy', 1, 'other_brand_ok', 'pending'),
    (28, 2, 'Sacos do lixo 30 L', NULL, 1, 'other_brand_ok', 'pending'),
    (28, 3, 'Lixívia 2 L', 'Neoblanc', 1, 'other_brand_ok', 'pending'),
    (29, 1, 'Salmão fresco (posta)', NULL, 2, 'other_brand_ok', 'pending'),
    (29, 2, 'Limões (rede)', NULL, 1, 'other_brand_ok', 'pending'),
    (29, 3, 'Arroz carolino 1 kg', 'Caçarola', 1, 'other_brand_ok', 'pending'),
    (30, 1, 'Pizza congelada', 'Dr. Oetker', 3, 'other_brand_ok', 'pending'),
    (30, 2, 'Refrigerante 1,5 L', 'Coca-Cola', 2, 'only_this_brand', 'pending'),
    (30, 3, 'Gelado (1 L)', 'Olá', 1, 'other_brand_ok', 'pending'),
    (31, 1, 'Papas para bebé', 'Nestum', 2, 'only_this_brand', 'pending'),
    (31, 2, 'Fraldas tamanho 3', 'Dodot', 1, 'only_this_brand', 'pending'),
    (31, 3, 'Maçãs (1 kg)', NULL, 1, 'other_brand_ok', 'pending'),
    (32, 1, 'Café moído 250 g', 'Delta', 1, 'only_this_brand', 'pending'),
    (32, 2, 'Açúcar branco 1 kg', NULL, 1, 'other_brand_ok', 'pending'),
    (32, 3, 'Queijo flamengo fatiado', 'Limiano', 1, 'other_brand_ok', 'pending'),
    (33, 1, 'Frango inteiro', NULL, 1, 'other_brand_ok', 'bought'),
    (33, 2, 'Batata (saco 2 kg)', NULL, 1, 'other_brand_ok', 'bought'),
    (33, 3, 'Azeite virgem extra 750 ml', 'Gallo', 1, 'other_brand_ok', 'alternative'),
    (33, 4, 'Salsa (molho)', NULL, 1, 'other_brand_ok', 'skipped');

INSERT INTO request_stores (request_id, store_id) VALUES
    (1, 1), (1, 2),
    (2, 3), (2, 4),
    (3, 1), (3, 3),
    (4, 1),
    (5, 1), (5, 3),
    (6, 1), (6, 2),
    (7, 1),
    (8, 1),
    (9, 1), (10, 1), (11, 3), (12, 2), (13, 1), (14, 1),
    (15, 1),
    (16, 5),
    (17, 6),
    (18, 7), (18, 3),
    (19, 8),
    (20, 5), (20, 8),
    (21, 6),
    (22, 2),
    (23, 8),
    (24, 6),
    (25, 6),
    (26, 7),
    (27, 5),
    (28, 8),
    (29, 1), (29, 7),
    (30, 5),
    (31, 6),
    (32, 7),
    (33, 6);

INSERT INTO request_groups (request_id, group_id) VALUES
    (1, 1),
    (3, 2),
    (4, 1),
    (7, 2),
    (8, 1),
    (25, 6),
    (26, 4),
    (27, 7),
    (28, 5),
    (29, 4),
    (30, 7),
    (31, 6),
    (32, 4),
    (33, 6);

INSERT INTO assignments (id, request_id, helper_id, accepted_at, amount, amount_verified, delivered_at, requester_confirmed_at, helper_confirmed_at, points_result, verified_by) VALUES
    (1, 3, 2, now() - interval '2 hours', NULL, false, NULL, NULL, NULL, NULL, NULL),
    (2, 4, 2, now() - interval '5 days', 23.47, true,
        now() - interval '4 days 20 hours', now() - interval '4 days 19 hours', now() - interval '4 days 18 hours', 'credited', 'continente_simulation'),
    (3, 8, 2, now() - interval '4 hours', 14.20, true, now() - interval '30 minutes', NULL, NULL, NULL, 'continente_simulation'),
    (4, 9, 2, now() - interval '85 days 5 hours', 18.40, true, now() - interval '85 days 2 hours', now() - interval '85 days 1 hour', now() - interval '85 days', 'credited', 'continente_simulation'),
    (5, 10, 2, now() - interval '78 days 5 hours', 22.10, true, now() - interval '78 days 2 hours', now() - interval '78 days 1 hour', now() - interval '78 days', 'credited', 'continente_simulation'),
    (6, 11, 2, now() - interval '64 days 5 hours', 15.75, true, now() - interval '64 days 2 hours', now() - interval '64 days 1 hour', now() - interval '64 days', 'credited', 'continente_simulation'),
    (7, 12, 2, now() - interval '57 days 5 hours', 31.20, true, now() - interval '57 days 2 hours', now() - interval '57 days 1 hour', now() - interval '57 days', 'credited', 'continente_simulation'),
    (8, 13, 2, now() - interval '50 days 5 hours', 12.60, true, now() - interval '50 days 2 hours', now() - interval '50 days 1 hour', now() - interval '50 days', 'credited', 'continente_simulation'),
    (9, 14, 2, now() - interval '43 days 5 hours', 19.90, true, now() - interval '43 days 2 hours', now() - interval '43 days 1 hour', now() - interval '43 days', 'credited', 'continente_simulation'),
    (10, 23, 7, now() - interval '10 days 6 hours', 21.35, true, now() - interval '10 days 3 hours', now() - interval '10 days 2 hours', now() - interval '10 days 1 hour', 'credited', 'continente_simulation'),
    (11, 24, 5, now() - interval '17 days 5 hours', 26.90, true, now() - interval '17 days 2 hours', now() - interval '17 days 1 hour', now() - interval '17 days', 'credited', 'continente_simulation'),
    (12, 32, 7, now() - interval '1 hour', NULL, false, NULL, NULL, NULL, NULL, NULL),
    (13, 33, 6, now() - interval '7 days 5 hours', 17.85, false, now() - interval '7 days 2 hours', now() - interval '7 days 1 hour', now() - interval '7 days', 'not_verified', NULL);

INSERT INTO till_transactions (id, request_id, store_id, card_number, amount, paid_at) VALUES
    (1, 4, 1, '2720004815162', 23.47, now() - interval '4 days 22 hours'),
    (2, 8, 1, '2720004815162', 14.20, now() - interval '1 hour'),
    (3, 9, 1, '2720004815162', 18.40, now() - interval '85 days 3 hours'),
    (4, 10, 1, '2720004815162', 22.10, now() - interval '78 days 3 hours'),
    (5, 11, 3, '2720004815162', 15.75, now() - interval '64 days 3 hours'),
    (6, 12, 2, '2720004815162', 31.20, now() - interval '57 days 3 hours'),
    (7, 13, 1, '2720004815162', 12.60, now() - interval '50 days 3 hours'),
    (8, 14, 1, '2720004815162', 19.90, now() - interval '43 days 3 hours'),
    (9, 23, 8, '2720005566778', 21.35, now() - interval '10 days 4 hours'),
    (10, 24, 6, '2720007719034', 26.90, now() - interval '17 days 3 hours');

-- Inês: +100 for each delivery, and 500 points used as discount at Continente Matosinhos (simulated): balance 200
INSERT INTO points_ledger (id, user_id, kind, request_id, store_id, points, created_at) VALUES
    (1, 2, 'delivery', 4, NULL, 100, now() - interval '4 days 18 hours'),
    (2, 2, 'delivery', 9, NULL, 100, now() - interval '85 days'),
    (3, 2, 'delivery', 10, NULL, 100, now() - interval '78 days'),
    (4, 2, 'delivery', 11, NULL, 100, now() - interval '64 days'),
    (5, 2, 'delivery', 12, NULL, 100, now() - interval '57 days'),
    (6, 2, 'delivery', 13, NULL, 100, now() - interval '50 days'),
    (7, 2, 'delivery', 14, NULL, 100, now() - interval '43 days'),
    (8, 2, 'discount_used', NULL, 1, -500, now() - interval '36 days'),
    (9, 7, 'delivery', 23, NULL, 100, now() - interval '10 days 1 hour'),
    (10, 5, 'delivery', 24, NULL, 100, now() - interval '17 days');

INSERT INTO ratings (id, request_id, from_user_id, to_user_id, stars, comment, created_at) VALUES
    (1, 4, 1, 2, 5, 'Muito simpática, trouxe tudo direitinho. Obrigada!', now() - interval '4 days 17 hours'),
    (2, 4, 2, 1, 5, NULL, now() - interval '4 days 16 hours'),
    (3, 23, 8, 7, 5, 'Rápido e simpático!', now() - interval '10 days'),
    (4, 23, 7, 8, 5, NULL, now() - interval '10 days'),
    (5, 24, 6, 5, 4, 'Tudo certo, obrigada.', now() - interval '17 days'),
    (6, 24, 5, 6, 5, NULL, now() - interval '17 days'),
    (7, 33, 10, 6, 5, 'Trouxe tudo, muito obrigado!', now() - interval '7 days'),
    (8, 33, 6, 10, 4, NULL, now() - interval '7 days');

-- requests.updated_at: the latest moment known for each demo request (same rule as the migration
-- database/migrations/2026-12-10_requests_updated_at.sql)
UPDATE requests r SET updated_at = greatest(
        r.created_at,
        (SELECT greatest(a.accepted_at, a.delivered_at, a.requester_confirmed_at, a.helper_confirmed_at)
           FROM assignments a WHERE a.request_id = r.id),
        (SELECT t.paid_at FROM till_transactions t WHERE t.request_id = r.id));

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
