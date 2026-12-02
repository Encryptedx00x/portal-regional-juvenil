-- ── Cargos padrão ─────────────────────────────
INSERT INTO roles (name, slug, scope_type, hierarchy_level, is_system) VALUES
('Administrador do Site', 'site_admin', 'global', 1, 1),
('Mestre Conselheiro Regional', 'mcr', 'regional', 10, 1),
('Mestre Conselheiro', 'mc', 'capitulo', 20, 1),
('Ilustre Comendador Cavaleiro', 'icc', 'priorado', 20, 1),
('Membro', 'membro', 'nenhum', 100, 1);

-- ── Permissões ────────────────────────────────
INSERT INTO permissions (slug, label, category) VALUES
('aprovar_usuarios', 'Aprovar ou rejeitar cadastros pendentes', 'Usuários'),
('editar_usuarios', 'Editar dados de outros usuários', 'Usuários'),
('atribuir_cargos', 'Atribuir cargos a usuários', 'Usuários'),
('atribuir_instituicoes', 'Vincular/desvincular usuários de instituições', 'Usuários'),
('resetar_senhas', 'Resetar senha de outros usuários', 'Usuários'),
('gerenciar_eventos', 'Criar, editar, excluir eventos', 'Conteúdo'),
('gerenciar_documentos', 'Fazer upload, editar, excluir documentos', 'Conteúdo'),
('configurar_acesso_documentos', 'Definir restrições de acesso a documentos', 'Conteúdo'),
('gerenciar_galeria', 'Gerenciar fotos e álbuns da galeria', 'Conteúdo'),
('gerenciar_noticias', 'Criar, editar, excluir comunicados', 'Conteúdo'),
('gerenciar_albuns', 'Criar, editar, excluir álbuns', 'Conteúdo'),
('gerenciar_capitulos', 'Gerenciar dados de capítulos/regionais/priorados', 'Institucional'),
('gerenciar_cargos', 'Criar, editar e excluir cargos e permissões', 'Sistema'),
('gerenciar_configuracoes', 'Alterar configurações gerais do sistema', 'Sistema'),
('gerenciar_graus', 'Gerenciar graus e graus de cavaleiro', 'Sistema'),
('visualizar_relatorios', 'Acessar relatórios e dados consolidados', 'Relatórios'),
('exportar_dados', 'Exportar dados em CSV/PDF', 'Relatórios'),
('confirmar_presenca', 'Confirmar presença em eventos', 'Pessoal'),
('visualizar_documentos', 'Acessar documentos (respeitando restrições)', 'Pessoal');

-- ── Permissões do Administrador do Site (todas) ──
INSERT INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions;

-- ── Permissões do MCR ─────────────────────────
INSERT INTO role_permissions (role_id, permission_id)
SELECT 2, id FROM permissions WHERE slug IN (
    'aprovar_usuarios','editar_usuarios','atribuir_cargos','atribuir_instituicoes',
    'resetar_senhas','gerenciar_eventos','gerenciar_documentos','configurar_acesso_documentos',
    'gerenciar_galeria','gerenciar_noticias','gerenciar_albuns','gerenciar_capitulos',
    'visualizar_relatorios','exportar_dados','confirmar_presenca','visualizar_documentos'
);

-- ── Permissões do MC ──────────────────────────
INSERT INTO role_permissions (role_id, permission_id)
SELECT 3, id FROM permissions WHERE slug IN (
    'aprovar_usuarios','editar_usuarios','atribuir_cargos','atribuir_instituicoes',
    'resetar_senhas','gerenciar_eventos','gerenciar_documentos','configurar_acesso_documentos',
    'gerenciar_galeria','gerenciar_albuns',
    'confirmar_presenca','visualizar_documentos'
);

-- ── Permissões do ICC ─────────────────────────
INSERT INTO role_permissions (role_id, permission_id)
SELECT 4, id FROM permissions WHERE slug IN (
    'aprovar_usuarios','editar_usuarios',
    'gerenciar_eventos','gerenciar_documentos','configurar_acesso_documentos',
    'confirmar_presenca','visualizar_documentos'
);

-- ── Permissões de Membro ──────────────────────
INSERT INTO role_permissions (role_id, permission_id)
SELECT 5, id FROM permissions WHERE slug IN (
    'confirmar_presenca','visualizar_documentos'
);

-- ── Graus ─────────────────────────────────────
INSERT INTO degrees (name, slug, has_knight_option, sort_order) VALUES
('Iniciático', 'iniciatico', 0, 1),
('Pleno', 'pleno', 1, 2);

-- ── Graus de cavaleiro ────────────────────────
INSERT INTO knight_grades (name, sort_order) VALUES
('Cavaleiro da Capela', 1),
('Cruz de Salém', 2),
('Ex-Templário', 3),
('Tríade', 4),
('Ébano', 5),
('Anon', 6),
('Cadência', 7);

-- Capitulos / Regionais / Priorados
INSERT INTO chapters (name, number, type, region_id, state, leader_name, term, logo_path, history) VALUES
('Região Norte Horizonte', '01', 'regional', NULL, NULL, 'Rafael Moreira Lima', '25/26', NULL, 'A Região Norte da Ordem Horizonte coordena capítulos e projetos regionais, promovendo liderança e serviço fraterno.'),
('Capítulo Praia Mansa', '101', 'chapter', 1, NULL, 'Lucas Andrade', '2026/A', NULL, 'Capítulo fundado para fortalecer a juventude da Ordem no litoral.'),
('Capítulo Estrela Guia', '102', 'chapter', 1, NULL, 'Pedro Alves Nunes', '2026/A', NULL, 'Capítulo referência em projetos comunitários e formação de lideranças.'),
('Capítulo Harmonia do Porto', '103', 'chapter', 1, NULL, 'Gabriel Souza Reis', '2026/A', NULL, 'Capítulo dedicado à integração fraterna na região do porto.'),
('Capítulo Vale Verde', '104', 'chapter', 1, NULL, 'Mateus Rocha', '2026/A', NULL, 'Capítulo com histórico de participação ativa em eventos regionais.'),
('Capítulo Luz do Oriente', '105', 'chapter', 1, NULL, 'Thiago Martins', '2026/A', NULL, 'Capítulo com forte atuação filantrópica na comunidade.'),
('Capítulo Aurora', '106', 'chapter', 1, NULL, 'Daniel Costa Prado', '2026/A', NULL, 'Capítulo voltado à formação de jovens líderes e integração regional.'),
('Priorado Guardiões da Serra', '107', 'priorado', 1, NULL, 'Bruno Teixeira', '25/26', NULL, 'Priorado ligado à tradição cavalheiresca da Ordem Horizonte.');

INSERT INTO leadership_terms (chapter_id, label, start_date, end_date, notes) VALUES
(2, '2026/A', '2026-01-01', '2026-06-30', 'Gestão de Lucas Andrade com foco em integração regional.'),
(3, '2026/A', '2026-01-01', '2026-06-30', 'Gestão de Pedro Alves Nunes com projetos filantrópicos.'),
(4, '2026/A', '2026-01-01', '2026-06-30', 'Gestão de Gabriel Souza Reis com ações comunitárias.'),
(5, '2026/A', '2026-01-01', '2026-06-30', 'Gestão de Mateus Rocha com foco em liderança.'),
(6, '2026/A', '2026-01-01', '2026-06-30', 'Gestão de Thiago Martins com eventos culturais.'),
(7, '2026/A', '2026-01-01', '2026-06-30', 'Gestão de Daniel Costa Prado com formação interna.'),
(8, '25/26', '2025-08-01', '2026-07-31', 'Gestão de Bruno Teixeira no priorado.');

INSERT INTO news_posts (title, slug, content, category, pinned, visibility, author_id) VALUES
('Calendário regional 2026 disponível', 'calendario-regional-2026', 'Confira as principais datas e eventos públicos da Região Norte para 2026.', 'Comunicado', 1, 'public', NULL),
('Campanha solidária arrecada alimentos', 'campanha-solidaria', 'Ação filantrópica regional mobilizou capítulos e priorado.', 'Filantropia', 0, 'public', NULL),
('Workshop de liderança jovem', 'workshop-lideranca', 'Evento formativo com palestras e oficinas para membros ativos.', 'Notícia', 0, 'public', NULL);

INSERT INTO albums (chapter_id, title, description, cover_photo_id, visibility, created_by) VALUES
(NULL, 'Sessão Magna 2025', 'Registro fotográfico da sessão magna regional.', NULL, 'public', NULL);

INSERT INTO photos (chapter_id, album_id, title, tags, visibility, file_path, uploaded_by) VALUES
(2, 1, 'Momento solene', 'sessao,magna', 'public', 'assets/images/placeholder.svg', NULL),
(3, 1, 'Homenagens especiais', 'evento,regional', 'public', 'assets/images/placeholder.svg', NULL),
(4, 1, 'Equipe regional', 'lideranca,regional', 'public', 'assets/images/placeholder.svg', NULL);

INSERT INTO events (chapter_id, title, description, location, start_datetime, end_datetime, category, visibility, allow_rsvp, created_by) VALUES
(NULL, 'Reunião Regional de Planejamento', 'Encontro para definir metas e projetos do semestre.', 'Vila Serena', '2026-02-15 09:00:00', '2026-02-15 12:00:00', 'Reunião', 'public', 1, NULL),
(2, 'Campanha do Agasalho', 'Ação filantrópica com arrecadação de roupas.', 'Praia Mansa', '2026-03-20 14:00:00', '2026-03-20 18:00:00', 'Filantropia', 'public', 1, NULL),
(8, 'Cerimônia do Priorado', 'Sessão solene do Priorado Guardiões da Serra.', 'Porto Alto', '2026-04-05 19:30:00', '2026-04-05 22:00:00', 'Cerimonial', 'public', 0, NULL);

INSERT INTO documents (chapter_id, title, description, category, tags, visibility, file_path, uploaded_by) VALUES
(NULL, 'Manual regional 2026', 'Documento oficial da região com diretrizes e procedimentos.', 'Manuais', 'regional,manual', 'members', 'uploads/placeholder.pdf', NULL);

-- ── Usuário admin padrão ──────────────────────
INSERT INTO users (name, email, password_hash, role_id, active, status, notify_email) VALUES
('Administrador Regional', 'admin@exemplo.local', '$2y$12$21s8Wq.gMpnC16HXhoof3.7Qu29fLRWEe0FRzJecsevtgs8r4WZby', 1, 1, 'active', 1);
