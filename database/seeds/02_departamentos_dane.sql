-- =====================================================================
-- Departamentos de Colombia con codigo DANE (DIVIPOLA)
-- =====================================================================
--
-- Los 32 departamentos y Bogota D.C. con su codigo DANE de dos digitos.
-- El importador de DIVIPOL (Fase B) NUNCA crea departamentos: necesita
-- que existan. Los municipios no se siembran aqui: se crean al importar
-- un archivo con codigos DANE (perfil esri_2026); despues el archivo de
-- la Registraduria resuelve sus municipios por nombre contra ellos.
--
-- Idempotente: INSERT IGNORE sobre la clave unica `codigo`, de modo que
-- no pisa los departamentos que una instalacion ya tenga.
-- =====================================================================

INSERT IGNORE INTO `departamentos` (`codigo`, `nombre`, `capital`, `region`, `created_at`, `updated_at`) VALUES
('05', 'Antioquia', 'Medellin', 'Andina', NOW(), NOW()),
('08', 'Atlantico', 'Barranquilla', 'Caribe', NOW(), NOW()),
('11', 'Bogota D.C.', 'Bogota', 'Andina', NOW(), NOW()),
('13', 'Bolivar', 'Cartagena de Indias', 'Caribe', NOW(), NOW()),
('15', 'Boyaca', 'Tunja', 'Andina', NOW(), NOW()),
('17', 'Caldas', 'Manizales', 'Andina', NOW(), NOW()),
('18', 'Caqueta', 'Florencia', 'Amazonia', NOW(), NOW()),
('19', 'Cauca', 'Popayan', 'Pacifica', NOW(), NOW()),
('20', 'Cesar', 'Valledupar', 'Caribe', NOW(), NOW()),
('23', 'Cordoba', 'Monteria', 'Caribe', NOW(), NOW()),
('25', 'Cundinamarca', 'Bogota', 'Andina', NOW(), NOW()),
('27', 'Choco', 'Quibdo', 'Pacifica', NOW(), NOW()),
('41', 'Huila', 'Neiva', 'Andina', NOW(), NOW()),
('44', 'La Guajira', 'Riohacha', 'Caribe', NOW(), NOW()),
('47', 'Magdalena', 'Santa Marta', 'Caribe', NOW(), NOW()),
('50', 'Meta', 'Villavicencio', 'Orinoquia', NOW(), NOW()),
('52', 'Narino', 'Pasto', 'Pacifica', NOW(), NOW()),
('54', 'Norte de Santander', 'Cucuta', 'Andina', NOW(), NOW()),
('63', 'Quindio', 'Armenia', 'Andina', NOW(), NOW()),
('66', 'Risaralda', 'Pereira', 'Andina', NOW(), NOW()),
('68', 'Santander', 'Bucaramanga', 'Andina', NOW(), NOW()),
('70', 'Sucre', 'Sincelejo', 'Caribe', NOW(), NOW()),
('73', 'Tolima', 'Ibague', 'Andina', NOW(), NOW()),
('76', 'Valle del Cauca', 'Cali', 'Pacifica', NOW(), NOW()),
('81', 'Arauca', 'Arauca', 'Orinoquia', NOW(), NOW()),
('85', 'Casanare', 'Yopal', 'Orinoquia', NOW(), NOW()),
('86', 'Putumayo', 'Mocoa', 'Amazonia', NOW(), NOW()),
('88', 'San Andres, Providencia y Santa Catalina', 'San Andres', 'Insular', NOW(), NOW()),
('91', 'Amazonas', 'Leticia', 'Amazonia', NOW(), NOW()),
('94', 'Guainia', 'Inirida', 'Amazonia', NOW(), NOW()),
('95', 'Guaviare', 'San Jose del Guaviare', 'Amazonia', NOW(), NOW()),
('97', 'Vaupes', 'Mitu', 'Amazonia', NOW(), NOW()),
('99', 'Vichada', 'Puerto Carreno', 'Orinoquia', NOW(), NOW());
