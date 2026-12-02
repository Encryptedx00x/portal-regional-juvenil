<?php
require_once __DIR__ . '/../app/helpers.php';
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/csrf.php';
require_once __DIR__ . '/../app/middleware.php';

$config = require __DIR__ . '/../app/config.php';

session_name($config['session']['name']);
session_set_cookie_params([
    'httponly' => $config['session']['httponly'],
    'secure' => $config['session']['secure'],
    'samesite' => $config['session']['samesite'],
    'path' => '/',
]);
session_start();

function detect_route_path(): string {
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    $scriptDir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');

    if ($scriptDir !== '' && $scriptDir !== '.' && str_starts_with($requestPath, $scriptDir)) {
        $requestPath = substr($requestPath, strlen($scriptDir));
    }

    $requestPath = preg_replace('#^/index\.php#', '', $requestPath) ?? $requestPath;
    $requestPath = preg_replace('#^/public/index\.php#', '', $requestPath) ?? $requestPath;
    $requestPath = preg_replace('#^/public#', '', $requestPath) ?? $requestPath;

    return trim($requestPath, '/');
}

$path = detect_route_path();
$segments = $path === '' ? [] : explode('/', $path);
$route = $segments[0] ?? '';
if ($route === 'index.php' || $route === 'public') {
    $route = '';
}

function page_data_home(): array {
    $region = db()->query("SELECT * FROM chapters WHERE type = 'regional' LIMIT 1")->fetch();
    $chapters = db()->query("SELECT * FROM chapters WHERE type IN ('chapter','priorado') ORDER BY type, number ASC")->fetchAll();
    $leaders = db()->query("SELECT id, name, number, type, leader_name, term, history FROM chapters WHERE leader_name IS NOT NULL AND leader_name <> '' ORDER BY CASE type WHEN 'regional' THEN 1 WHEN 'priorado' THEN 2 ELSE 3 END, number ASC")->fetchAll();
    $news = db()->query("SELECT * FROM news_posts WHERE visibility = 'public' ORDER BY created_at DESC LIMIT 3")->fetchAll();
    $events = db()->query("SELECT * FROM events WHERE visibility = 'public' ORDER BY start_datetime ASC LIMIT 6")->fetchAll();
    return compact('region', 'chapters', 'leaders', 'news', 'events');
}

function load_public_leadership_history(int $chapterId): array {
    $stmt = db()->prepare(
        'SELECT * FROM leadership_terms WHERE chapter_id = ? AND is_visible = 1 ORDER BY sort_order ASC, start_date DESC, id DESC'
    );
    $stmt->execute([$chapterId]);
    $terms = $stmt->fetchAll();

    $termOfficersByTerm = [];
    $termIds = array_map(static fn(array $term): int => (int)$term['id'], $terms);
    if (!empty($termIds)) {
        $termPlaceholders = implode(',', array_fill(0, count($termIds), '?'));
        $stmt = db()->prepare("SELECT * FROM term_officers WHERE term_id IN ($termPlaceholders) ORDER BY term_id ASC, order_index ASC, id ASC");
        $stmt->execute($termIds);
        foreach ($stmt->fetchAll() as $officer) {
            $termOfficersByTerm[(int)$officer['term_id']][] = $officer;
        }
    }

    return [
        'terms' => $terms,
        'termOfficersByTerm' => $termOfficersByTerm,
    ];
}

function normalize_month_filter(?string $month): string {
    $value = trim((string)$month);
    return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? $value : '';
}

function normalize_month_number($value): int {
    $month = (int)$value;
    return ($month >= 1 && $month <= 12) ? $month : (int)date('n');
}

function normalize_year_number($value): int {
    $year = (int)$value;
    return ($year >= 2020 && $year <= 2100) ? $year : (int)date('Y');
}

switch ($route) {
    case '':
        $data = page_data_home();
        $data['title'] = 'Região Norte Horizonte';
        render('pages/home', $data);
        break;
    case 'regiao':
        $region = db()->query("SELECT * FROM chapters WHERE type = 'regional' LIMIT 1")->fetch();
        $leadershipHistory = ['terms' => [], 'termOfficersByTerm' => []];
        if ($region) {
            $leadershipHistory = load_public_leadership_history((int)$region['id']);
        }
        render('pages/regiao', [
            'title' => 'Região',
            'region' => $region,
            'terms' => $leadershipHistory['terms'],
            'termOfficersByTerm' => $leadershipHistory['termOfficersByTerm'],
        ]);
        break;
    case 'capitulos':
        $query = $_GET['q'] ?? '';
        if ($query) {
            $stmt = db()->prepare("SELECT * FROM chapters WHERE type IN ('chapter') AND (name LIKE ? OR number LIKE ?) ORDER BY number ASC");
            $stmt->execute(['%' . $query . '%', '%' . $query . '%']);
            $chapters = $stmt->fetchAll();
        } else {
            $chapters = db()->query("SELECT * FROM chapters WHERE type = 'chapter' ORDER BY number ASC")->fetchAll();
        }
        render('pages/capitulos', ['title' => 'Capítulos', 'chapters' => $chapters, 'query' => $query]);
        break;
    case 'capitulo':
        $id = $segments[1] ?? '';
        if (!$id) {
            http_response_code(404);
            echo 'Capítulo não encontrado.';
            break;
        }
        $stmt = db()->prepare('SELECT * FROM chapters WHERE id = ?');
        $stmt->execute([$id]);
        $chapter = $stmt->fetch();
        if (!$chapter) {
            http_response_code(404);
            echo 'Capítulo não encontrado.';
            break;
        }
        $leadershipHistory = load_public_leadership_history((int)$chapter['id']);
        $gallery = db()->prepare("SELECT * FROM photos WHERE chapter_id = ? AND visibility = 'public' ORDER BY created_at DESC LIMIT 6");
        $gallery->execute([$id]);
        $events = db()->prepare("SELECT * FROM events WHERE chapter_id = ? AND visibility = 'public' ORDER BY start_datetime DESC LIMIT 3");
        $events->execute([$id]);
        render('pages/capitulo', [
            'title' => $chapter['name'],
            'chapter' => $chapter,
            'terms' => $leadershipHistory['terms'],
            'termOfficersByTerm' => $leadershipHistory['termOfficersByTerm'],
            'gallery' => $gallery->fetchAll(),
            'events' => $events->fetchAll(),
        ]);
        break;
    case 'priorado':
        $priorado = db()->query("SELECT * FROM chapters WHERE type = 'priorado' LIMIT 1")->fetch();
        $leadershipHistory = ['terms' => [], 'termOfficersByTerm' => []];
        if ($priorado) {
            $leadershipHistory = load_public_leadership_history((int)$priorado['id']);
        }
        render('pages/priorado', [
            'title' => 'Priorado',
            'priorado' => $priorado,
            'terms' => $leadershipHistory['terms'],
            'termOfficersByTerm' => $leadershipHistory['termOfficersByTerm'],
        ]);
        break;
    case 'galeria':
        $albums = db()->query("SELECT * FROM albums WHERE visibility = 'public' ORDER BY created_at DESC")->fetchAll();
        $chapters = db()->query("SELECT id, name, type FROM chapters WHERE type IN ('chapter','priorado') ORDER BY type, number ASC")->fetchAll();
        $filters = [
            'album_id' => $_GET['album_id'] ?? '',
            'chapter_id' => $_GET['chapter_id'] ?? '',
            'tag' => trim($_GET['tag'] ?? ''),
            'q' => trim($_GET['q'] ?? ''),
        ];
        $sql = "SELECT * FROM photos WHERE visibility = 'public'";
        $params = [];
        if ($filters['album_id']) {
            $sql .= " AND album_id = ?";
            $params[] = $filters['album_id'];
        }
        if ($filters['chapter_id']) {
            $sql .= " AND chapter_id = ?";
            $params[] = $filters['chapter_id'];
        }
        if ($filters['tag']) {
            $sql .= " AND tags LIKE ?";
            $params[] = '%' . $filters['tag'] . '%';
        }
        if ($filters['q']) {
            $sql .= " AND title LIKE ?";
            $params[] = '%' . $filters['q'] . '%';
        }
        $sql .= " ORDER BY created_at DESC LIMIT 24";
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $photos = $stmt->fetchAll();
        render('pages/galeria', ['title' => 'Galeria', 'albums' => $albums, 'photos' => $photos, 'chapters' => $chapters, 'filters' => $filters]);
        break;
    case 'album':
        $id = $segments[1] ?? '';
        $stmt = db()->prepare('SELECT * FROM albums WHERE id = ?');
        $stmt->execute([$id]);
        $album = $stmt->fetch();
        if (!$album) {
            http_response_code(404);
            echo 'Álbum não encontrado.';
            break;
        }
        $stmt = db()->prepare("SELECT * FROM photos WHERE album_id = ? AND visibility = 'public' ORDER BY created_at DESC");
        $stmt->execute([$id]);
        render('pages/album', ['title' => $album['title'], 'album' => $album, 'photos' => $stmt->fetchAll()]);
        break;
    case 'noticias':
        $posts = db()->query("SELECT * FROM news_posts WHERE visibility = 'public' ORDER BY pinned DESC, created_at DESC")->fetchAll();
        render('pages/noticias', ['title' => 'Notícias e Comunicados', 'posts' => $posts]);
        break;
    case 'post':
        $slug = $segments[1] ?? '';
        $stmt = db()->prepare('SELECT * FROM news_posts WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        $post = $stmt->fetch();
        if (!$post) {
            http_response_code(404);
            echo 'Post não encontrado.';
            break;
        }
        render('pages/post', ['title' => $post['title'], 'post' => $post]);
        break;
    case 'eventos':
        $chapters = db()->query("SELECT id, name FROM chapters WHERE type IN ('chapter','priorado') ORDER BY number ASC")->fetchAll();
        $monthParam = normalize_month_filter($_GET['month'] ?? '');
        $selectedYear = 2026;
        $monthNumParam = (string)($_GET['month_num'] ?? '');
        $selectedMonth = $monthNumParam === 'all' ? 'all' : ($monthParam ? (int)substr($monthParam, 5, 2) : normalize_month_number($monthNumParam ?: date('n')));
        $filters = [
            'chapter_id' => $_GET['chapter_id'] ?? '',
            'category' => $_GET['category'] ?? '',
            'month' => is_int($selectedMonth) ? sprintf('%04d-%02d', $selectedYear, $selectedMonth) : '',
            'month_num' => $selectedMonth,
            'year' => $selectedYear,
            'only_events' => is_mobile_request() ? '1' : (isset($_GET['filtered']) ? (isset($_GET['only_events']) ? '1' : '0') : '1'),
            'q' => trim($_GET['q'] ?? ''),
        ];
        $sql = "SELECT events.*, chapters.name AS chapter_name, chapters.type AS chapter_type
                FROM events
                LEFT JOIN chapters ON chapters.id = events.chapter_id
                WHERE events.visibility = 'public'";
        $params = [];
        if ($filters['chapter_id']) {
            $sql .= " AND events.chapter_id = ?";
            $params[] = $filters['chapter_id'];
        }
        if ($filters['category']) {
            $sql .= " AND events.category = ?";
            $params[] = $filters['category'];
        }
        if ($filters['month']) {
            $monthStart = $filters['month'] . '-01 00:00:00';
            $monthEnd = date('Y-m-d H:i:s', strtotime($monthStart . ' +1 month'));
            $sql .= " AND events.start_datetime >= ? AND events.start_datetime < ?";
            $params[] = $monthStart;
            $params[] = $monthEnd;
        }
        if ($filters['q']) {
            $sql .= " AND events.title LIKE ?";
            $params[] = '%' . $filters['q'] . '%';
        }
        $sql .= " ORDER BY events.start_datetime ASC";
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $events = $stmt->fetchAll();
        $categories = db()->query("SELECT DISTINCT category FROM events WHERE visibility = 'public' AND category <> '' ORDER BY category ASC")->fetchAll();
        render('pages/eventos', ['title' => 'Eventos Públicos', 'events' => $events, 'chapters' => $chapters, 'filters' => $filters, 'categories' => $categories]);
        break;
    case 'evento':
        $eventId = filter_var($segments[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($eventId === false) {
            http_response_code(404);
            echo 'Evento não encontrado.';
            break;
        }
        $stmt = db()->prepare("SELECT * FROM events WHERE id = ? AND visibility = 'public' LIMIT 1");
        $stmt->execute([$eventId]);
        $event = $stmt->fetch();
        if (!$event) {
            http_response_code(404);
            echo 'Evento não encontrado.';
            break;
        }
        if (isset($_GET['ics'])) {
            header('Content-Type: text/calendar; charset=utf-8');
            header('Content-Disposition: attachment; filename=evento-' . $event['id'] . '.ics');
            $ics = "BEGIN:VCALENDAR\nVERSION:2.0\nBEGIN:VEVENT\n";
            $ics .= "SUMMARY:" . $event['title'] . "\n";
            $ics .= "DESCRIPTION:" . $event['description'] . "\n";
            $ics .= "LOCATION:" . $event['location'] . "\n";
            $ics .= "DTSTART:" . gmdate('Ymd\\THis\\Z', strtotime($event['start_datetime'])) . "\n";
            if (!empty($event['end_datetime'])) {
                $ics .= "DTEND:" . gmdate('Ymd\\THis\\Z', strtotime($event['end_datetime'])) . "\n";
            }
            $ics .= "END:VEVENT\nEND:VCALENDAR";
            echo $ics;
            exit;
        }
        render('pages/evento', ['title' => $event['title'], 'event' => $event]);
        break;
    case 'login':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!verify_csrf()) {
                http_response_code(400);
                echo 'Token inválido.';
                exit;
            }
            $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
            $password = $_POST['password'] ?? '';
            if ($email && $password) {
                $loginResult = auth_login($email, $password);
                if ($loginResult === 'success') {
                    if (auth_must_change_password()) {
                        redirect('trocar-senha');
                    }
                    redirect('membro');
                } elseif ($loginResult === 'pending') {
                    $info = 'Seu cadastro está aguardando aprovação de um administrador.';
                } elseif ($loginResult === 'rejected') {
                    $error = 'Seu cadastro foi rejeitado. Entre em contato com um administrador.';
                } else {
                    $error = 'Credenciais inválidas.';
                }
            } else {
                $error = 'Preencha email e senha.';
            }
        }
        render('pages/login', ['title' => 'Entrar', 'error' => $error ?? null, 'info' => $info ?? null]);
        break;
    case 'cadastro':
        $success = false;
        $degrees = db()->query('SELECT * FROM degrees ORDER BY sort_order')->fetchAll();
        $allChapters = db()->query("SELECT * FROM chapters WHERE type = 'chapter' ORDER BY name")->fetchAll();
        $priories = db()->query("SELECT * FROM chapters WHERE type = 'priorado' ORDER BY name")->fetchAll();
        $knightGrades = db()->query('SELECT * FROM knight_grades ORDER BY sort_order')->fetchAll();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!verify_csrf()) {
                http_response_code(400);
                echo 'Token inválido.';
                exit;
            }
            $name = normalize_person_name($_POST['name'] ?? '');
            $member_id = trim($_POST['member_id'] ?? '');
            $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
            $password = $_POST['password'] ?? '';
            $degreeId = (int)($_POST['degree_id'] ?? 0);
            if ($name && $member_id && $email && strlen($password) >= 8 && $degreeId) {
                $ok = auth_register([
                    'name' => $name,
                    'email' => $email,
                    'password' => $password,
                    'member_id' => $member_id,
                    'degree_id' => $degreeId,
                    'is_knight' => !empty($_POST['is_knight']),
                    'knight_grade_id' => (int)($_POST['knight_grade_id'] ?? 0),
                    'priory_id' => (int)($_POST['priory_id'] ?? 0),
                    'chapters' => $_POST['chapters'] ?? [],
                ]);
                if ($ok) {
                    $success = true;
                } else {
                    $error = 'Email já cadastrado.';
                }
            } else {
                $error = 'Preencha todos os campos obrigatórios e use senha com 8+ caracteres.';
            }
        }
        render('pages/cadastro', [
            'title' => 'Cadastro',
            'error' => $error ?? null,
            'success' => $success,
            'degrees' => $degrees,
            'chapters' => $allChapters,
            'priories' => $priories,
            'knightGrades' => $knightGrades,
        ]);
        break;
    case 'trocar-senha':
        require_login();
        if (!auth_must_change_password()) {
            redirect('membro');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!verify_csrf()) {
                http_response_code(400);
                echo 'Token inválido.';
                exit;
            }
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            if (strlen($newPassword) >= 8 && $newPassword === $confirmPassword) {
                $user = auth_user();
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmt = db()->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?');
                $stmt->execute([$hash, $user['id']]);
                $_SESSION['user']['must_change_password'] = 0;
                redirect('membro');
            } else {
                if (strlen($newPassword) < 8) {
                    $error = 'A nova senha deve ter pelo menos 8 caracteres.';
                } else {
                    $error = 'As senhas não coincidem.';
                }
            }
        }
        render('pages/trocar-senha', ['title' => 'Trocar Senha', 'error' => $error ?? null]);
        break;
    case 'logout':
        auth_logout();
        redirect('');
        break;
    case 'membro':
        require_login();
        require_password_changed();
        render('pages/membro', ['title' => 'Área do membro']);
        break;
    case 'membro-calendario':
        require_login();
        require_password_changed();
        if (!auth_reload_session()) { // garante managed_chapter_id e permissões atualizados
            redirect('login');
        }
        $user = auth_user();
        $isAdmin = user_has_permission('gerenciar_eventos');

        // Scope data for this user
        $calManagedChapterIds = user_managed_chapter_ids();
        $calMyScope = $user['_role']['scope_type'] ?? 'nenhum';
        $calendarManagedChapterIds = array_map('intval', $calManagedChapterIds);

        $calendarEventMutationFail = function (int $status, string $message): void {
            http_response_code($status);
            echo $message;
            exit;
        };

        $calendarEventScopeAllows = function (?int $chapterId) use ($calMyScope, $calendarManagedChapterIds): bool {
            if ($calMyScope === 'global') {
                return true;
            }
            if ($chapterId === null) return $calMyScope === 'global';

            return in_array($chapterId, $calendarManagedChapterIds, true);
        };

        $loadAuthorizedCalendarEvent = function (int $eventId) use ($calendarEventScopeAllows, $calendarEventMutationFail): array {
            if ($eventId <= 0) {
                $calendarEventMutationFail(400, 'Evento inválido.');
            }

            $stmt = db()->prepare('SELECT * FROM events WHERE id = ? LIMIT 1');
            $stmt->execute([$eventId]);
            $event = $stmt->fetch();
            if (!$event) {
                $calendarEventMutationFail(404, 'Evento não encontrado.');
            }

            $eventChapterId = $event['chapter_id'] !== null ? (int)$event['chapter_id'] : null;
            if (!$calendarEventScopeAllows($eventChapterId)) {
                $calendarEventMutationFail(403, 'Sem permissão para gerenciar este evento.');
            }

            return $event;
        };

        $authorizeSubmittedCalendarChapter = function (?int $chapterId) use ($calendarEventScopeAllows, $calendarEventMutationFail): void {
            if ($calendarEventScopeAllows($chapterId)) {
                return;
            }

            $calendarEventMutationFail(403, 'Sem permissão para criar ou mover evento neste capítulo.');
        };

        // Handle POST actions (admin only)
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdmin) {
            if (!verify_csrf()) {
                http_response_code(400);
                echo 'Token inválido.';
                exit;
            }
            $action = $_POST['action'] ?? '';

            if ($action === 'save_event') {
                $eventId = (int)($_POST['event_id'] ?? 0);
                $rawChapterId = $_POST['chapter_id'] ?? '';
                $postChapterId = ($rawChapterId !== '' && (int)$rawChapterId > 0) ? (int)$rawChapterId : null;

                // For capitulo/priorado scope with no chapter set: use first managed chapter as fallback,
                // then authorize the final target explicitly below.
                if ($postChapterId === null && in_array($calMyScope, ['capitulo', 'priorado'], true) && !empty($calendarManagedChapterIds)) {
                    $postChapterId = $calendarManagedChapterIds[0];
                }

                if ($eventId !== 0) {
                    $existingEvent = $loadAuthorizedCalendarEvent($eventId);
                }
                $authorizeSubmittedCalendarChapter($postChapterId);

                $title = normalize_event_text($_POST['title'] ?? '');
                $category = normalize_event_text($_POST['category'] ?? '');
                $startDatetime = trim($_POST['start_datetime'] ?? '');

                if ($title && $startDatetime) {
                    if ($eventId) {
                        $stmt = db()->prepare('UPDATE events SET title=?, description=?, location=?, start_datetime=?, end_datetime=?, category=?, visibility=?, chapter_id=?, allow_rsvp=? WHERE id=?');
                        $stmt->execute([
                            $title,
                            trim($_POST['description'] ?? ''),
                            trim($_POST['location'] ?? ''),
                            $startDatetime,
                            ($_POST['end_datetime'] ?? '') ?: null,
                            $category,
                            $_POST['visibility'] ?? 'members',
                            $postChapterId,
                            isset($_POST['allow_rsvp']) ? 1 : 0,
                            $eventId,
                        ]);
                        $updatedRows = $stmt->rowCount();
                        if ($updatedRows === 0) {
                            $stillExists = db()->prepare('SELECT COUNT(*) FROM events WHERE id = ?');
                            $stillExists->execute([$eventId]);
                            if ((int)$stillExists->fetchColumn() !== 1) {
                                $calendarEventMutationFail(409, 'Evento não foi atualizado.');
                            }
                        } elseif ($updatedRows !== 1) {
                            $calendarEventMutationFail(409, 'Evento não foi atualizado.');
                        }

                        $logStmt = db()->prepare('INSERT INTO audit_log (user_id, action, entity_type, entity_id, created_at) VALUES (?, ?, ?, ?, NOW())');
                        $logStmt->execute([$user['id'], 'update', 'event', $eventId]);
                    } else {
                        $stmt = db()->prepare('INSERT INTO events (title, description, location, start_datetime, end_datetime, category, visibility, chapter_id, allow_rsvp, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
                        $stmt->execute([
                            $title,
                            trim($_POST['description'] ?? ''),
                            trim($_POST['location'] ?? ''),
                            $startDatetime,
                            ($_POST['end_datetime'] ?? '') ?: null,
                            $category,
                            $_POST['visibility'] ?? 'members',
                            $postChapterId,
                            isset($_POST['allow_rsvp']) ? 1 : 0,
                            $user['id'],
                        ]);
                        $newId = db()->lastInsertId();
                        $logStmt = db()->prepare('INSERT INTO audit_log (user_id, action, entity_type, entity_id, created_at) VALUES (?, ?, ?, ?, NOW())');
                        $logStmt->execute([$user['id'], 'create', 'event', $newId]);
                    }
                }
                redirect('membro-calendario');
            }

            if ($action === 'delete_event') {
                $eventId = (int)($_POST['event_id'] ?? 0);
                $event = $loadAuthorizedCalendarEvent($eventId);
                $stmt = db()->prepare('DELETE FROM events WHERE id = ?');
                $stmt->execute([$eventId]);
                if ($stmt->rowCount() !== 1) {
                    $calendarEventMutationFail(409, 'Evento não foi removido.');
                }

                $logStmt = db()->prepare('INSERT INTO audit_log (user_id, action, entity_type, entity_id, created_at) VALUES (?, ?, ?, ?, NOW())');
                $logStmt->execute([$user['id'], 'delete', 'event', $eventId]);
                redirect('membro-calendario');
            }
        }
        $monthParam = normalize_month_filter($_GET['month'] ?? '');
        $selectedYear = 2026;
        $monthNumParam = (string)($_GET['month_num'] ?? '');
        $selectedMonth = $monthNumParam === 'all' ? 'all' : ($monthParam ? (int)substr($monthParam, 5, 2) : normalize_month_number($monthNumParam ?: date('n')));
        $filters = [
            'chapter_id' => $_GET['chapter_id'] ?? '',
            'category' => $_GET['category'] ?? '',
            'month' => is_int($selectedMonth) ? sprintf('%04d-%02d', $selectedYear, $selectedMonth) : '',
            'month_num' => $selectedMonth,
            'year' => $selectedYear,
            'only_events' => is_mobile_request() ? '1' : (isset($_GET['filtered']) ? (isset($_GET['only_events']) ? '1' : '0') : '1'),
        ];
        $sql = "SELECT events.*, chapters.name AS chapter_name, chapters.type AS chapter_type
                FROM events
                LEFT JOIN chapters ON chapters.id = events.chapter_id
                WHERE events.visibility IN ('members','public')";
        $params = [];
        $viewIds = [];
        if (!$isAdmin) {
            // Membros: mostrar eventos dos seus capítulos + regionais (chapter_id NULL)
            $viewIds = array_unique(array_map('intval', array_merge(
                $user['_chapter_ids'] ?? [],
                $calManagedChapterIds
            )));
            if (!empty($viewIds)) {
                $placeholders = implode(',', array_fill(0, count($viewIds), '?'));
                $sql .= " AND (events.chapter_id IS NULL OR events.chapter_id IN ($placeholders))";
                $params = array_merge($params, $viewIds);
            }
            // Se não tem capítulos vinculados, mostrar apenas eventos regionais
            if (empty($viewIds)) {
                $sql .= " AND events.chapter_id IS NULL";
            }
        }
        // Admins veem todos os eventos (filtragem de edição é feita na UI/save)
        if ($filters['chapter_id']) {
            $sql .= " AND events.chapter_id = ?";
            $params[] = $filters['chapter_id'];
        }
        if ($filters['category']) {
            $sql .= " AND events.category = ?";
            $params[] = $filters['category'];
        }
        if ($filters['month']) {
            $monthStart = $filters['month'] . '-01 00:00:00';
            $monthEnd = date('Y-m-d H:i:s', strtotime($monthStart . ' +1 month'));
            $sql .= " AND events.start_datetime >= ? AND events.start_datetime < ?";
            $params[] = $monthStart;
            $params[] = $monthEnd;
        }
        $sql .= " ORDER BY events.start_datetime ASC";
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $events = $stmt->fetchAll();
        $allChaptersRaw = db()->query("SELECT id, name FROM chapters WHERE type IN ('chapter','priorado') ORDER BY number ASC")->fetchAll();
        // For scoped admins, filter the chapter list used in the event form
        if ($isAdmin && $calMyScope !== 'global' && !empty($calManagedChapterIds)) {
            $chaptersForForm = array_values(array_filter($allChaptersRaw, fn($c) => in_array((int)$c['id'], $calManagedChapterIds, false)));
        } else {
            $chaptersForForm = $allChaptersRaw;
        }
        $chapters = $allChaptersRaw; // for filter bar (members see all chapters)
        $categorySql = "SELECT DISTINCT events.category FROM events WHERE events.visibility IN ('members','public') AND events.category <> ''";
        $categoryParams = [];
        if (!$isAdmin && !empty($viewIds)) {
            $cPlaceholders = implode(',', array_fill(0, count($viewIds), '?'));
            $categorySql .= " AND (events.chapter_id IS NULL OR events.chapter_id IN ($cPlaceholders))";
            $categoryParams = array_merge($categoryParams, $viewIds);
        }
        $categorySql .= " ORDER BY events.category ASC";
        $categoryStmt = db()->prepare($categorySql);
        $categoryStmt->execute($categoryParams);
        $categories = $categoryStmt->fetchAll();
        render('pages/membro-calendario', [
            'title'           => 'Calendário',
            'events'          => $events,
            'chapters'        => $chapters,
            'filters'         => $filters,
            'categories'      => $categories,
            'isAdmin'         => $isAdmin,
            'allChapters'     => $chaptersForForm,
            'calMyScope'      => $calMyScope,
            'calManagedIds'   => $calManagedChapterIds,
        ]);
        break;
    case 'membro-documentos':
        require_login();
        require_password_changed();
        $user = auth_user();
        $isAdmin = user_has_permission('gerenciar_documentos');
        $config = require __DIR__ . '/../app/config.php';

        // Handle POST actions (admin only)
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdmin) {
            if (!verify_csrf()) {
                http_response_code(400);
                echo 'Token inválido.';
                exit;
            }
            require_once __DIR__ . '/../app/uploads.php';
            $action = $_POST['action'] ?? '';

            if ($action === 'upload_document') {
                $title = trim($_POST['title'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $category = trim($_POST['category'] ?? '');
                $tags = trim($_POST['tags'] ?? '');
                $visibility = $_POST['visibility'] ?? 'members';
                $chapterId = !empty($_POST['chapter_id']) ? (int)$_POST['chapter_id'] : null;

                if ($title && !empty($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
                    $upload = handle_upload(
                        $_FILES['file'],
                        $config['uploads']['documents_path'],
                        ['pdf', 'docx', 'doc', 'xlsx', 'xls', 'pptx', 'png', 'jpg', 'jpeg', 'zip'],
                        ['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/msword', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'image/png', 'image/jpeg', 'application/zip'],
                        $config['uploads']['max_size']
                    );
                    if (empty($upload['error'])) {
                        $relativePath = 'uploads/documents/' . basename($upload['path']);
                        $stmt = db()->prepare('INSERT INTO documents (chapter_id, title, description, category, tags, visibility, file_path, uploaded_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())');
                        $stmt->execute([$chapterId, $title, $description, $category, $tags, $visibility, $relativePath, $user['id']]);
                        $logStmt = db()->prepare('INSERT INTO audit_log (user_id, action, entity_type, entity_id, created_at) VALUES (?, ?, ?, ?, NOW())');
                        $logStmt->execute([$user['id'], 'upload', 'document', db()->lastInsertId()]);
                    }
                }
                redirect('membro-documentos');
            }

            if ($action === 'edit_document') {
                $docId = (int)($_POST['doc_id'] ?? 0);
                $title = trim($_POST['title'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $category = trim($_POST['category'] ?? '');
                $tags = trim($_POST['tags'] ?? '');
                $visibility = $_POST['visibility'] ?? 'members';
                $chapterId = !empty($_POST['chapter_id']) ? (int)$_POST['chapter_id'] : null;
                if ($docId > 0 && $title) {
                    $stmt = db()->prepare('UPDATE documents SET title=?, description=?, category=?, tags=?, visibility=?, chapter_id=? WHERE id=?');
                    $stmt->execute([$title, $description, $category, $tags, $visibility, $chapterId, $docId]);
                    $logStmt = db()->prepare('INSERT INTO audit_log (user_id, action, entity_type, entity_id, created_at) VALUES (?, ?, ?, ?, NOW())');
                    $logStmt->execute([$user['id'], 'update', 'document', $docId]);
                }
                redirect('membro-documentos');
            }

            if ($action === 'delete_document') {
                $docId = (int)($_POST['doc_id'] ?? 0);
                if ($docId > 0) {
                    $stmt = db()->prepare('SELECT file_path FROM documents WHERE id = ?');
                    $stmt->execute([$docId]);
                    $doc = $stmt->fetch();
                    if ($doc) {
                        $fullPath = __DIR__ . '/../' . $doc['file_path'];
                        if (file_exists($fullPath)) @unlink($fullPath);
                        $stmt = db()->prepare('DELETE FROM documents WHERE id = ?');
                        $stmt->execute([$docId]);
                        $logStmt = db()->prepare('INSERT INTO audit_log (user_id, action, entity_type, entity_id, created_at) VALUES (?, ?, ?, ?, NOW())');
                        $logStmt->execute([$user['id'], 'delete', 'document', $docId]);
                    }
                }
                redirect('membro-documentos');
            }
        }

        // Fetch documents
        $userChapterIds = $user['_chapter_ids'] ?? [];
        if (!$isAdmin && !empty($userChapterIds)) {
            $placeholders = implode(',', array_fill(0, count($userChapterIds), '?'));
            $sql = "SELECT * FROM documents WHERE visibility IN ('members','public') AND (chapter_id IS NULL OR chapter_id IN ($placeholders))";
            $params = $userChapterIds;
        } elseif (!$isAdmin) {
            $sql = "SELECT * FROM documents WHERE visibility IN ('members','public') AND chapter_id IS NULL";
            $params = [];
        } else {
            $sql = "SELECT * FROM documents WHERE visibility IN ('members','public')";
            $params = [];
        }
        $filters = [
            'category' => $_GET['category'] ?? '',
            'tag' => trim($_GET['tag'] ?? ''),
        ];
        if ($filters['category']) {
            $sql .= " AND category = ?";
            $params[] = $filters['category'];
        }
        if ($filters['tag']) {
            $sql .= " AND tags LIKE ?";
            $params[] = '%' . $filters['tag'] . '%';
        }
        $sql .= " ORDER BY created_at DESC";
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $documents = $stmt->fetchAll();
        $chapters = db()->query("SELECT id, name FROM chapters WHERE type IN ('chapter','priorado') ORDER BY number ASC")->fetchAll();
        render('pages/membro-documentos', ['title' => 'Documentos', 'documents' => $documents, 'filters' => $filters, 'isAdmin' => $isAdmin, 'chapters' => $chapters]);
        break;
    case 'membro-galeria':
        require_login();
        require_password_changed();
        $user = auth_user();
        $isAdmin = user_has_permission('gerenciar_galeria');
        $config = require __DIR__ . '/../app/config.php';

        // POST handlers (admin only)
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdmin) {
            if (!verify_csrf()) { http_response_code(400); echo 'Token inválido.'; exit; }
            require_once __DIR__ . '/../app/uploads.php';
            $action = $_POST['action'] ?? '';

            if ($action === 'upload_media') {
                $title = trim($_POST['title'] ?? '');
                $tags = trim($_POST['tags'] ?? '');
                $visibility = $_POST['visibility'] ?? 'members';
                $albumId = !empty($_POST['album_id']) ? (int)$_POST['album_id'] : null;
                $chapterId = !empty($_POST['chapter_id']) ? (int)$_POST['chapter_id'] : null;

                if ($title && !empty($_FILES['media']) && $_FILES['media']['error'] === UPLOAD_ERR_OK) {
                    $upload = handle_upload(
                        $_FILES['media'],
                        $config['uploads']['photos_path'],
                        ['png','jpg','jpeg','gif','webp','mp4','webm'],
                        ['image/png','image/jpeg','image/gif','image/webp','video/mp4','video/webm'],
                        $config['uploads']['max_size']
                    );
                    if (empty($upload['error'])) {
                        $relativePath = 'uploads/photos/' . basename($upload['path']);
                        $stmt = db()->prepare('INSERT INTO photos (chapter_id, album_id, title, tags, visibility, file_path, uploaded_by, created_at) VALUES (?,?,?,?,?,?,?,NOW())');
                        $stmt->execute([$chapterId, $albumId, $title, $tags, $visibility, $relativePath, $user['id']]);
                        $logStmt = db()->prepare('INSERT INTO audit_log (user_id, action, entity_type, entity_id, created_at) VALUES (?,?,?,?,NOW())');
                        $logStmt->execute([$user['id'], 'upload', 'photo', db()->lastInsertId()]);
                    }
                }
                redirect('membro-galeria');
            }

            if ($action === 'edit_media') {
                $photoId = (int)($_POST['photo_id'] ?? 0);
                $title = trim($_POST['title'] ?? '');
                $tags = trim($_POST['tags'] ?? '');
                $visibility = $_POST['visibility'] ?? 'members';
                if ($photoId > 0 && $title) {
                    $stmt = db()->prepare('UPDATE photos SET title=?, tags=?, visibility=? WHERE id=?');
                    $stmt->execute([$title, $tags, $visibility, $photoId]);
                    $logStmt = db()->prepare('INSERT INTO audit_log (user_id, action, entity_type, entity_id, created_at) VALUES (?,?,?,?,NOW())');
                    $logStmt->execute([$user['id'], 'update', 'photo', $photoId]);
                }
                redirect('membro-galeria');
            }

            if ($action === 'delete_media') {
                $photoId = (int)($_POST['photo_id'] ?? 0);
                if ($photoId > 0) {
                    $stmt = db()->prepare('SELECT file_path FROM photos WHERE id = ?');
                    $stmt->execute([$photoId]);
                    $row = $stmt->fetch();
                    if ($row) {
                        $fp = __DIR__ . '/../' . $row['file_path'];
                        if (file_exists($fp)) @unlink($fp);
                        $stmt = db()->prepare('DELETE FROM photos WHERE id = ?');
                        $stmt->execute([$photoId]);
                        $logStmt = db()->prepare('INSERT INTO audit_log (user_id, action, entity_type, entity_id, created_at) VALUES (?,?,?,?,NOW())');
                        $logStmt->execute([$user['id'], 'delete', 'photo', $photoId]);
                    }
                }
                redirect('membro-galeria');
            }
        }

        // Fetch data
        $albums = db()->query("SELECT id, title FROM albums ORDER BY created_at DESC")->fetchAll();
        $chapters = db()->query("SELECT id, name FROM chapters WHERE type IN ('chapter','priorado') ORDER BY number ASC")->fetchAll();
        $userChapterIds = $user['_chapter_ids'] ?? [];
        if (!$isAdmin && !empty($userChapterIds)) {
            $placeholders = implode(',', array_fill(0, count($userChapterIds), '?'));
            $sql = "SELECT * FROM photos WHERE visibility IN ('members','public') AND (chapter_id IS NULL OR chapter_id IN ($placeholders)) ORDER BY created_at DESC";
            $stmt = db()->prepare($sql);
            $stmt->execute($userChapterIds);
        } else {
            $sql = "SELECT * FROM photos WHERE visibility IN ('members','public') ORDER BY created_at DESC";
            $stmt = db()->prepare($sql);
            $stmt->execute();
        }
        $photos = $stmt->fetchAll();
        render('pages/membro-galeria', ['title' => 'Galeria', 'photos' => $photos, 'albums' => $albums, 'chapters' => $chapters, 'isAdmin' => $isAdmin]);
        break;
    case 'membro-rsvp':
        require_login();
        require_password_changed();
        $user = auth_user();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!verify_csrf()) {
                http_response_code(400);
                echo 'Token inválido.';
                exit;
            }

            $eventId = filter_var($_POST['event_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $status = (string)($_POST['status'] ?? '');
            if ($eventId === false || !in_array($status, ['yes', 'maybe', 'no'], true)) {
                http_response_code(400);
                echo 'RSVP inválido.';
                exit;
            }

            $stmt = db()->prepare("SELECT events.id, events.start_datetime FROM events WHERE events.id = ? AND events.visibility IN ('members','public') AND events.allow_rsvp = 1 AND events.start_datetime >= NOW() LIMIT 1");
            $stmt->execute([$eventId]);
            $event = $stmt->fetch();
            if (!$event) {
                http_response_code(404);
                echo 'Evento indisponível para RSVP.';
                exit;
            }

            $stmt = db()->prepare('SELECT status FROM event_rsvp WHERE event_id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$eventId, $user['id']]);
            $currentStatus = $stmt->fetchColumn() ?: '';

            if ($currentStatus === $status) {
                $stmt = db()->prepare('DELETE FROM event_rsvp WHERE event_id = ? AND user_id = ?');
                $stmt->execute([$eventId, $user['id']]);
            } else {
                $stmt = db()->prepare('INSERT INTO event_rsvp (event_id, user_id, status, updated_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE status = VALUES(status), updated_at = NOW()');
                $stmt->execute([$eventId, $user['id'], $status]);
            }

            redirect('membro-rsvp');
        }
        $events = db()->query("SELECT events.*, chapters.name AS chapter_name, chapters.number AS chapter_number, chapters.type AS chapter_type FROM events LEFT JOIN chapters ON chapters.id = events.chapter_id WHERE events.visibility IN ('members','public') AND events.allow_rsvp = 1 ORDER BY CASE WHEN events.chapter_id IS NULL THEN 0 WHEN chapters.type = 'regional' THEN 0 WHEN chapters.type = 'chapter' THEN 1 WHEN chapters.type = 'priorado' THEN 2 ELSE 3 END, chapters.number ASC, events.start_datetime ASC")->fetchAll();
        $eventGroups = [];
        foreach ($events as $event) {
            $chapterType = (string)($event['chapter_type'] ?? '');
            if ($event['chapter_id'] === null || $chapterType === 'regional') {
                $groupKey = 'regional';
                $groupLabel = 'Regional';
                $groupType = 'regional';
                $groupSort = 0;
            } elseif ($chapterType === 'priorado') {
                $groupKey = 'priorado:' . (string)$event['chapter_id'];
                $groupLabel = 'Priorado ' . trim((string)($event['chapter_name'] ?? ''));
                $groupType = 'priorado';
                $groupSort = 2;
            } else {
                $groupKey = 'chapter:' . (string)$event['chapter_id'];
                $groupLabel = 'Capítulo ' . trim((string)($event['chapter_name'] ?? ''));
                $groupType = 'chapter';
                $groupSort = 1;
            }

            $chapterNumber = trim((string)($event['chapter_number'] ?? ''));
            if ($chapterNumber !== '' && $groupType !== 'regional') {
                $groupLabel .= ' nº ' . $chapterNumber;
            }

            if (!isset($eventGroups[$groupKey])) {
                $eventGroups[$groupKey] = [
                    'key' => $groupKey,
                    'label' => trim($groupLabel),
                    'type' => $groupType,
                    'sort' => $groupSort,
                    'events' => [],
                ];
            }

            $eventGroups[$groupKey]['events'][] = $event;
        }
        uasort($eventGroups, static function (array $left, array $right): int {
            return [$left['sort'], $left['label']] <=> [$right['sort'], $right['label']];
        });
        $rsvpCounts = [];
        $rsvpLists = [];
        $userRsvps = [];
        // Fetch user's own RSVP status for each event
        $stmtUser = db()->prepare('SELECT event_id, status FROM event_rsvp WHERE user_id = ?');
        $stmtUser->execute([$user['id']]);
        foreach ($stmtUser->fetchAll() as $row) {
            $userRsvps[(int)$row['event_id']] = $row['status'];
        }
        $rsvpManagedChapterIds = array_map('intval', user_managed_chapter_ids());
        $rsvpMyScope = $user['_role']['scope_type'] ?? 'nenhum';
        $rsvpAdminEventScopeAllows = function (?int $chapterId) use ($rsvpMyScope, $rsvpManagedChapterIds): bool {
            if ($rsvpMyScope === 'global') {
                return true;
            }
            if ($chapterId === null) return $rsvpMyScope === 'global';

            return in_array($chapterId, $rsvpManagedChapterIds, true);
        };
        if (user_is_admin()) {
            foreach ($events as $event) {
                $eventChapterId = $event['chapter_id'] !== null ? (int)$event['chapter_id'] : null;
                if (!$rsvpAdminEventScopeAllows($eventChapterId)) {
                    continue;
                }
                $stmt = db()->prepare('SELECT status, COUNT(*) as total FROM event_rsvp WHERE event_id = ? GROUP BY status');
                $stmt->execute([$event['id']]);
                $counts = ['yes' => 0, 'maybe' => 0, 'no' => 0];
                foreach ($stmt->fetchAll() as $row) {
                    $counts[$row['status']] = (int)$row['total'];
                }
                $rsvpCounts[$event['id']] = $counts;
                $stmt = db()->prepare('SELECT users.name, event_rsvp.status FROM event_rsvp JOIN users ON users.id = event_rsvp.user_id WHERE event_id = ? ORDER BY users.name ASC');
                $stmt->execute([$event['id']]);
                $rsvpLists[$event['id']] = $stmt->fetchAll();
            }
        }
        render('pages/membro-rsvp', ['title' => 'Confirmação de Presença', 'events' => $events, 'eventGroups' => $eventGroups, 'rsvpCounts' => $rsvpCounts, 'rsvpLists' => $rsvpLists, 'userRsvps' => $userRsvps]);
        break;
    case 'rsvp-export':
        require_login();
        require_password_changed();
        require_permission('exportar_dados');
        $eventId = filter_var($segments[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($eventId === false) {
            http_response_code(404);
            echo 'Evento não encontrado.';
            break;
        }

        $exportUser = auth_user();
        $rsvpExportManagedChapterIds = array_map('intval', user_managed_chapter_ids());
        $rsvpExportScope = $exportUser['_role']['scope_type'] ?? 'nenhum';
        $rsvpExportScopeAllows = function (?int $chapterId) use ($rsvpExportScope, $rsvpExportManagedChapterIds): bool {
            if ($rsvpExportScope === 'global') {
                return true;
            }
            if ($chapterId === null) return $rsvpExportScope === 'global';

            return in_array($chapterId, $rsvpExportManagedChapterIds, true);
        };

        $stmt = db()->prepare('SELECT * FROM events WHERE id = ? LIMIT 1');
        $stmt->execute([$eventId]);
        $event = $stmt->fetch();
        if (!$event) {
            http_response_code(404);
            echo 'Evento não encontrado.';
            break;
        }
        $eventChapterId = $event['chapter_id'] !== null ? (int)$event['chapter_id'] : null;
        if (!$rsvpExportScopeAllows($eventChapterId)) {
            http_response_code(403);
            echo 'Sem permissão para exportar este evento.';
            break;
        }

        $stmt = db()->prepare('SELECT users.name, users.email, event_rsvp.status FROM event_rsvp JOIN users ON users.id = event_rsvp.user_id WHERE event_id = ? ORDER BY users.name ASC');
        $stmt->execute([$eventId]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=rsvp-' . $eventId . '.csv');
        $output = fopen('php://output', 'w');
        fputcsv($output, ['Nome', 'Email', 'Status']);
        foreach ($stmt->fetchAll() as $row) {
            fputcsv($output, [$row['name'], $row['email'], $row['status']]);
        }
        fclose($output);
        exit;
    default:
        http_response_code(404);
        echo 'Página não encontrada.';
}
