<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With, X-User-Id");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

define('DATA_DIR', dirname(__DIR__) . '/data/tasks');
define('USERS_FILE', dirname(__DIR__) . '/data/users.json');
define('TEAMS_FILE', dirname(__DIR__) . '/data/teams.json');
define('NOTIFICATIONS_FILE', dirname(__DIR__) . '/data/notifications.json');
define('WORK_LOG_FILE', dirname(__DIR__) . '/data/work_log.json');

function log_work_time($user_id, $task_id, $project, $hours, $description = '') {
    if ($hours <= 0.0) return;
    $log = [];
    if (file_exists(WORK_LOG_FILE)) {
        $log = json_decode(file_get_contents(WORK_LOG_FILE), true) ?? [];
    }
    $log[] = [
        'id' => 'log_' . uniqid() . '_' . rand(100, 999),
        'user_id' => $user_id,
        'task_id' => $task_id,
        'project' => $project,
        'hours' => $hours,
        'description' => $description,
        'date' => date('Y-m-d'),
        'created_at' => date('Y-m-d H:i:s')
    ];
    file_put_contents(WORK_LOG_FILE, json_encode($log, JSON_PRETTY_PRINT));
}

// Ensure data directory exists
if (!is_dir(DATA_DIR)) {
    mkdir(DATA_DIR, 0777, true);
    // Seed directories
    mkdir(DATA_DIR . '/100001_Posteingang', 0777, true);
    mkdir(DATA_DIR . '/100002_Entwicklung', 0777, true);
    mkdir(DATA_DIR . '/100003_Marketing', 0777, true);
}

// User Helpers
function get_users() {
    if (!file_exists(USERS_FILE)) {
        return [];
    }
    return json_decode(file_get_contents(USERS_FILE), true) ?? [];
}

function save_users($users) {
    return file_put_contents(USERS_FILE, json_encode($users, JSON_PRETTY_PRINT)) !== false;
}

// Team Helpers
function get_teams() {
    if (!file_exists(TEAMS_FILE)) {
        return [];
    }
    return json_decode(file_get_contents(TEAMS_FILE), true) ?? [];
}

function save_teams($teams) {
    return file_put_contents(TEAMS_FILE, json_encode($teams, JSON_PRETTY_PRINT)) !== false;
}

function get_encryption_key() {
    $key_file = dirname(__DIR__) . '/data/secret_key.txt';
    if (!file_exists($key_file)) {
        $key = bin2hex(random_bytes(16));
        file_put_contents($key_file, $key);
    } else {
        $key = trim(file_get_contents($key_file));
    }
    return $key;
}

function encrypt_password($password) {
    if (empty($password)) return '';
    $key = get_encryption_key();
    $iv = random_bytes(16);
    $encrypted = openssl_encrypt($password, 'aes-256-cbc', $key, 0, $iv);
    return base64_encode($iv) . '::' . $encrypted;
}

function decrypt_password($encrypted_data) {
    if (empty($encrypted_data)) return '';
    $key = get_encryption_key();
    $parts = explode('::', $encrypted_data, 2);
    if (count($parts) === 2) {
        $iv = base64_decode($parts[0]);
        $encrypted = $parts[1];
        return openssl_decrypt($encrypted, 'aes-256-cbc', $key, 0, $iv);
    }
    return '';
}

function parse_md_project($filepath) {
    if (!file_exists($filepath)) {
        return null;
    }
    $content = file_get_contents($filepath);
    $pattern = '/^---\r?\n(.*?)\r?\n---\r?\n(.*)/s';
    
    $frontmatter = [];
    $body = $content;
    
    if (preg_match($pattern, $content, $matches)) {
        $frontmatter_str = $matches[1];
        $body = $matches[2];
        
        $lines = explode("\n", $frontmatter_str);
        foreach ($lines as $line) {
            $parts = explode(":", $line, 2);
            if (count($parts) === 2) {
                $key = trim($parts[0]);
                $value = trim($parts[1]);
                $value = preg_replace('/^["\']|["\']$/', '', $value);
                $frontmatter[$key] = $value;
            }
        }
    }
    
    return [
        'frontmatter' => $frontmatter,
        'body' => trim($body)
    ];
}

function save_md_project($filepath, $frontmatter, $body) {
    $str = "---\n";
    foreach ($frontmatter as $key => $value) {
        $str .= "$key: \"$value\"\n";
    }
    $str .= "---\n";
    $str .= $body;
    return file_put_contents($filepath, $str) !== false;
}

// Utility: parse markdown task file
function parse_md_task($filepath) {
    if (!file_exists($filepath)) {
        return null;
    }
    $content = file_get_contents($filepath);
    $pattern = '/^---\r?\n(.*?)\r?\n---\r?\n(.*)/s';
    
    $frontmatter = [];
    $body = $content;
    
    if (preg_match($pattern, $content, $matches)) {
        $frontmatter_str = $matches[1];
        $body = $matches[2];
        
        $lines = explode("\n", $frontmatter_str);
        foreach ($lines as $line) {
            $parts = explode(":", $line, 2);
            if (count($parts) === 2) {
                $key = trim($parts[0]);
                $value = trim($parts[1]);
                // Strip outer quotes if present
                $value = preg_replace('/^["\']|["\']$/', '', $value);
                $frontmatter[$key] = $value;
            }
        }
    }
    
    // Ensure basic keys are set
    $frontmatter['title'] = $frontmatter['title'] ?? basename($filepath, '.md');
    $frontmatter['status'] = $frontmatter['status'] ?? 'todo';
    $frontmatter['priority'] = $frontmatter['priority'] ?? 'medium';
    $frontmatter['due_date'] = $frontmatter['due_date'] ?? '';
    $frontmatter['assignee_user'] = $frontmatter['assignee_user'] ?? '';
    $frontmatter['assignee_team'] = $frontmatter['assignee_team'] ?? '';
    $frontmatter['assignee_users'] = $frontmatter['assignee_users'] ?? '';
    $frontmatter['assignee_teams'] = $frontmatter['assignee_teams'] ?? '';
    $frontmatter['created_at'] = $frontmatter['created_at'] ?? date('Y-m-d H:i:s', filemtime($filepath));
    $frontmatter['planned_hours'] = isset($frontmatter['planned_hours']) ? (float)$frontmatter['planned_hours'] : 0.0;
    $frontmatter['spent_hours'] = isset($frontmatter['spent_hours']) ? (float)$frontmatter['spent_hours'] : 0.0;
    $frontmatter['timer_start'] = $frontmatter['timer_start'] ?? '';
    
    // Decode subtasks
    $subtasks_raw = $frontmatter['subtasks'] ?? '[]';
    $subtasks_raw = stripslashes($subtasks_raw);
    $frontmatter['subtasks'] = json_decode($subtasks_raw, true) ?? [];
    
    return [
        'id' => basename($filepath, '.md'),
        'filename' => basename($filepath),
        'frontmatter' => $frontmatter,
        'body' => trim($body)
    ];
}

// Utility: save markdown task file
function save_md_task($filepath, $frontmatter, $body) {
    $str = "---\n";
    foreach ($frontmatter as $key => $value) {
        $str .= "$key: \"$value\"\n";
    }
    $str .= "---\n";
    $str .= $body;
    
    $dir = dirname($filepath);
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    
    return file_put_contents($filepath, $str) !== false;
}

// Helper: Slugify string for safe filenames
function slugify($text) {
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower($text);
    
    if (empty($text)) {
        return 'n-a';
    }
    return $text;
}

// Notifications Helpers
function get_all_notifications() {
    if (!file_exists(NOTIFICATIONS_FILE)) {
        return [];
    }
    return json_decode(file_get_contents(NOTIFICATIONS_FILE), true) ?? [];
}

function save_all_notifications($notifications) {
    $dir = dirname(NOTIFICATIONS_FILE);
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    return file_put_contents(NOTIFICATIONS_FILE, json_encode($notifications, JSON_PRETTY_PRINT)) !== false;
}

function add_notification($user_id, $text, $type, $project = null, $task_id = null) {
    $notifications = get_all_notifications();
    $notif = [
        'id' => 'notif_' . uniqid() . '_' . rand(100, 999),
        'user_id' => $user_id,
        'text' => $text,
        'type' => $type,
        'created_at' => date('Y-m-d H:i:s'),
        'read' => false
    ];
    if ($project !== null) {
        $notif['project'] = $project;
    }
    if ($task_id !== null) {
        $notif['task_id'] = $task_id;
    }
    $notifications[] = $notif;
    save_all_notifications($notifications);
}

// Comments Helpers
function get_comments($project) {
    $project = str_replace('..', '', $project);
    $comments_file = DATA_DIR . '/' . $project . '/_comments.json';
    if (!file_exists($comments_file)) {
        return [];
    }
    return json_decode(file_get_contents($comments_file), true) ?? [];
}

function save_comments($project, $comments) {
    $project = str_replace('..', '', $project);
    $comments_file = DATA_DIR . '/' . $project . '/_comments.json';
    $dir = dirname($comments_file);
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    return file_put_contents($comments_file, json_encode($comments, JSON_PRETTY_PRINT)) !== false;
}

// Task Comments Helpers
function get_task_comments($project, $task_id) {
    $project = str_replace('..', '', $project);
    $comments_file = DATA_DIR . '/' . $project . '/_task_comments.json';
    if (!file_exists($comments_file)) {
        return [];
    }
    $all_comments = json_decode(file_get_contents($comments_file), true) ?? [];
    return $all_comments[$task_id] ?? [];
}

function save_task_comments($project, $task_id, $task_comments) {
    $project = str_replace('..', '', $project);
    $comments_file = DATA_DIR . '/' . $project . '/_task_comments.json';
    $dir = dirname($comments_file);
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    $all_comments = [];
    if (file_exists($comments_file)) {
        $all_comments = json_decode(file_get_contents($comments_file), true) ?? [];
    }
    $all_comments[$task_id] = $task_comments;
    return file_put_contents($comments_file, json_encode($all_comments, JSON_PRETTY_PRINT)) !== false;
}

function get_all_subdirs($dir, $base_dir = '') {
    $result = [];
    if (!is_dir($dir)) return $result;
    $files = scandir($dir);
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }
        if ($file === '_wiki') {
            continue;
        }
        $path = $dir . '/' . $file;
        if (is_dir($path)) {
            $rel_path = $base_dir ? $base_dir . '/' . $file : $file;
            $result[] = $rel_path;
            $result = array_merge($result, get_all_subdirs($path, $rel_path));
        }
    }
    return $result;
}

function get_all_tasks_recursive($dir, $base_dir = '') {
    $result = [];
    if (!is_dir($dir)) return $result;
    
    $comments_file = $dir . '/_task_comments.json';
    $comments_data = [];
    if (file_exists($comments_file)) {
        $comments_data = json_decode(file_get_contents($comments_file), true) ?? [];
    }

    $files = scandir($dir);
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }
        if ($file === '_wiki') {
            continue;
        }
        $path = $dir . '/' . $file;
        if (is_dir($path)) {
            $rel_path = $base_dir ? $base_dir . '/' . $file : $file;
            $result = array_merge($result, get_all_tasks_recursive($path, $rel_path));
        } elseif (is_file($path) && pathinfo($path, PATHINFO_EXTENSION) === 'md') {
            $task = parse_md_task($path);
            if ($task) {
                $task['project'] = $base_dir ?: '100001_Posteingang';
                $task_id = $task['id'];
                $task['comments_count'] = isset($comments_data[$task_id]) ? count($comments_data[$task_id]) : 0;
                $result[] = $task;
            }
        }
    }
    return $result;
}

function get_user_role_from_header() {
    $user_id = '';
    if (isset($_SERVER['HTTP_X_USER_ID'])) {
        $user_id = $_SERVER['HTTP_X_USER_ID'];
    } elseif (isset($_GET['user_id'])) {
        $user_id = $_GET['user_id'];
    }
    
    if (empty($user_id)) {
        return 'viewer'; // Default to viewer
    }
    
    $users = get_users();
    foreach ($users as $u) {
        if ($u['id'] === $user_id) {
            return $u['role'];
        }
    }
    return 'viewer';
}

$action = $_GET['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$write_actions = [
    'save_task', 'delete_task', 'create_project', 
    'add_task_comment', 'add_comment', 
    'save_user', 'delete_user', 'save_team', 'delete_team',
    'bulk_create_tasks', 'quick_create_task', 'archive_email',
    'bulk_move_tasks', 'bulk_copy_tasks', 'bulk_update_tasks',
    'archive_task', 'save_project_details', 'save_credentials',
    'save_wiki_page', 'delete_wiki_page', 'archive_project', 'unarchive_project', 'edit_work_log'
];

$admin_only_actions = [
    'save_user', 'delete_user', 'save_team', 'delete_team',
    'archive_task', 'download_backup', 'archive_project', 'unarchive_project'
];

if (in_array($action, $write_actions)) {
    $role = get_user_role_from_header();
    if ($role === 'viewer') {
        http_response_code(403);
        echo json_encode(['error' => 'Rechtepruefung fehlgeschlagen: Betrachter (viewer) duerfen keine Aenderungen vornehmen.']);
        exit;
    }
    if (in_array($action, $admin_only_actions) && $role !== 'admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Rechtepruefung fehlgeschlagen: Diese Aktion ist nur Administratoren (admin) gestattet.']);
        exit;
    }
}

switch ($action) {
    case 'list_projects':
        $show_archived = isset($_GET['show_archived']) && $_GET['show_archived'] === 'true';
        $subdirs = get_all_subdirs(DATA_DIR);
        $filtered_dirs = [];
        foreach ($subdirs as $dir) {
            $proj_md_file = DATA_DIR . '/' . $dir . '/_project.md';
            $is_archived = false;
            if (file_exists($proj_md_file)) {
                $parsed = parse_md_project($proj_md_file);
                if ($parsed && isset($parsed['frontmatter']['archived']) && $parsed['frontmatter']['archived'] === 'true') {
                    $is_archived = true;
                }
            }
            if ($show_archived) {
                if ($is_archived) {
                    $filtered_dirs[] = $dir;
                }
            } else {
                if (!$is_archived) {
                    $filtered_dirs[] = $dir;
                }
            }
        }
        echo json_encode(['projects' => $filtered_dirs]);
        break;

    case 'archive_project':
        $project = trim($input['project'] ?? '');
        if (empty($project)) {
            http_response_code(400);
            echo json_encode(['error' => 'Projektname ist erforderlich.']);
            exit;
        }
        $project_dir = DATA_DIR . '/' . $project;
        if (!is_dir($project_dir)) {
            http_response_code(404);
            echo json_encode(['error' => 'Projekt nicht gefunden.']);
            exit;
        }
        
        $project_md_file = $project_dir . '/_project.md';
        $frontmatter = [];
        $body = '';
        if (file_exists($project_md_file)) {
            $parsed = parse_md_project($project_md_file);
            if ($parsed) {
                $frontmatter = $parsed['frontmatter'] ?? [];
                $body = $parsed['body'] ?? '';
            }
        }
        $frontmatter['archived'] = 'true';
        if (save_md_project($project_md_file, $frontmatter, $body)) {
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Fehler beim Archivieren des Projekts.']);
        }
        break;

    case 'unarchive_project':
        $project = trim($input['project'] ?? '');
        if (empty($project)) {
            http_response_code(400);
            echo json_encode(['error' => 'Projektname ist erforderlich.']);
            exit;
        }
        $project_dir = DATA_DIR . '/' . $project;
        if (!is_dir($project_dir)) {
            http_response_code(404);
            echo json_encode(['error' => 'Projekt nicht gefunden.']);
            exit;
        }
        
        $project_md_file = $project_dir . '/_project.md';
        $frontmatter = [];
        $body = '';
        if (file_exists($project_md_file)) {
            $parsed = parse_md_project($project_md_file);
            if ($parsed) {
                $frontmatter = $parsed['frontmatter'] ?? [];
                $body = $parsed['body'] ?? '';
            }
        }
        $frontmatter['archived'] = 'false';
        if (save_md_project($project_md_file, $frontmatter, $body)) {
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Fehler beim Dearchivieren des Projekts.']);
        }
        break;

    case 'get_project_details':
        $project = trim($_GET['project'] ?? '');
        if (empty($project)) {
            http_response_code(400);
            echo json_encode(['error' => 'Projektname ist erforderlich.']);
            exit;
        }
        
        $project_dir = DATA_DIR . '/' . $project;
        if (!is_dir($project_dir)) {
            http_response_code(404);
            echo json_encode(['error' => 'Projekt nicht gefunden.']);
            exit;
        }
        
        // 1. Lese _project.md
        $project_md_file = $project_dir . '/_project.md';
        $frontmatter = [
            'repository_url' => '',
            'tech_stack' => '',
            'contact_person' => ''
        ];
        $body = '';
        if (file_exists($project_md_file)) {
            $parsed = parse_md_project($project_md_file);
            if ($parsed) {
                $frontmatter = array_merge($frontmatter, $parsed['frontmatter']);
                $body = $parsed['body'];
            }
        }
        
        // 2. Lese _credentials.json (rollenabhängig)
        $role = get_user_role_from_header();
        $credentials = [];
        if ($role !== 'viewer') {
            $creds_file = $project_dir . '/_credentials.json';
            if (file_exists($creds_file)) {
                $raw_creds = json_decode(file_get_contents($creds_file), true) ?? [];
                foreach ($raw_creds as $c) {
                    $c['password'] = isset($c['password_encrypted']) ? decrypt_password($c['password_encrypted']) : '';
                    $credentials[] = $c;
                }
            }
        }
        
        echo json_encode([
            'frontmatter' => $frontmatter,
            'body' => $body,
            'credentials' => $credentials
        ]);
        break;

    case 'save_project_details':
        $project = trim($input['project'] ?? '');
        $frontmatter = $input['frontmatter'] ?? [];
        $body = trim($input['body'] ?? '');
        
        if (empty($project)) {
            http_response_code(400);
            echo json_encode(['error' => 'Projektname ist erforderlich.']);
            exit;
        }
        
        $project_dir = DATA_DIR . '/' . $project;
        if (!is_dir($project_dir)) {
            http_response_code(404);
            echo json_encode(['error' => 'Projekt nicht gefunden.']);
            exit;
        }
        
        $project_md_file = $project_dir . '/_project.md';
        if (save_md_project($project_md_file, $frontmatter, $body)) {
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Fehler beim Speichern der Projektdaten.']);
        }
        break;

    case 'save_credentials':
        $project = trim($input['project'] ?? '');
        $credentials_input = $input['credentials'] ?? [];
        
        if (empty($project)) {
            http_response_code(400);
            echo json_encode(['error' => 'Projektname ist erforderlich.']);
            exit;
        }
        
        $project_dir = DATA_DIR . '/' . $project;
        if (!is_dir($project_dir)) {
            http_response_code(404);
            echo json_encode(['error' => 'Projekt nicht gefunden.']);
            exit;
        }
        
        $creds_file = $project_dir . '/_credentials.json';
        $to_save = [];
        foreach ($credentials_input as $c) {
            $id = $c['id'] ?? 'cred_' . uniqid() . '_' . rand(100, 999);
            $environment = trim($c['environment'] ?? '');
            $url = trim($c['url'] ?? '');
            $username = trim($c['username'] ?? '');
            $password = $c['password'] ?? '';
            $notes = trim($c['notes'] ?? '');
            
            $to_save[] = [
                'id' => $id,
                'environment' => $environment,
                'url' => $url,
                'username' => $username,
                'password_encrypted' => encrypt_password($password),
                'notes' => $notes
            ];
        }
        
        if (file_put_contents($creds_file, json_encode($to_save, JSON_PRETTY_PRINT)) !== false) {
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Fehler beim Speichern der Zugangsdaten.']);
        }
        break;

    case 'list_wiki_pages':
        $project = trim($_GET['project'] ?? '');
        if (empty($project)) {
            http_response_code(400);
            echo json_encode(['error' => 'Projektname ist erforderlich.']);
            exit;
        }
        
        $wiki_dir = DATA_DIR . '/' . $project . '/_wiki';
        if (!is_dir($wiki_dir)) {
            mkdir($wiki_dir, 0777, true);
        }
        
        // Erzeuge eine Standardseite, falls leer
        $home_file = $wiki_dir . '/Home.md';
        if (!file_exists($home_file)) {
            $default_content = "# Willkommen im Wiki\n\nHier können Sie Dokumentationen für Ihr Projekt hinterlegen.\n\n## Erste Schritte\n- Klicken Sie auf \"Bearbeiten\", um diese Seite anzupassen.\n- Erstellen Sie neue Seiten im Menü links.\n\n## Diagramme mit Mermaid\nSie können Diagramme direkt in Ihre Dokumentation einbetten! Nutzen Sie dafür einen Fenced Code Block mit der Kennung `mermaid`:\n\n```mermaid\ngraph TD\n    A[Start] --> B(Prozess)\n    B --> C{Entscheidung}\n    C -->|Ja| D[Ergebnis 1]\n    C -->|Nein| E[Ergebnis 2]\n```\n";
            file_put_contents($home_file, $default_content);
        }
        
        $pages = [];
        $files = scandir($wiki_dir);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;
            if (pathinfo($file, PATHINFO_EXTENSION) === 'md') {
                $pages[] = pathinfo($file, PATHINFO_FILENAME);
            }
        }
        
        sort($pages);
        echo json_encode(['pages' => $pages]);
        break;

    case 'get_wiki_page':
        $project = trim($_GET['project'] ?? '');
        $page = slugify(trim($_GET['page'] ?? 'Home'));
        if (empty($project) || empty($page)) {
            http_response_code(400);
            echo json_encode(['error' => 'Projektname und Seitenname sind erforderlich.']);
            exit;
        }
        
        $filepath = DATA_DIR . '/' . $project . '/_wiki/' . $page . '.md';
        if (!file_exists($filepath)) {
            http_response_code(404);
            echo json_encode(['error' => 'Seite nicht gefunden.']);
            exit;
        }
        
        echo json_encode([
            'page' => $page,
            'body' => file_get_contents($filepath)
        ]);
        break;

    case 'save_wiki_page':
        $project = trim($input['project'] ?? '');
        $page = slugify(trim($input['page'] ?? 'Home'));
        $body = $input['body'] ?? '';
        
        if (empty($project) || empty($page)) {
            http_response_code(400);
            echo json_encode(['error' => 'Projektname und Seitenname sind erforderlich.']);
            exit;
        }
        
        $wiki_dir = DATA_DIR . '/' . $project . '/_wiki';
        if (!is_dir($wiki_dir)) {
            mkdir($wiki_dir, 0777, true);
        }
        
        $filepath = $wiki_dir . '/' . $page . '.md';
        if (file_put_contents($filepath, $body) !== false) {
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Fehler beim Speichern der Wiki-Seite.']);
        }
        break;

    case 'delete_wiki_page':
        $project = trim($input['project'] ?? '');
        $page = slugify(trim($input['page'] ?? ''));
        
        if (empty($project) || empty($page)) {
            http_response_code(400);
            echo json_encode(['error' => 'Projektname und Seitenname sind erforderlich.']);
            exit;
        }
        
        if ($page === 'home' || $page === 'Home') {
            http_response_code(400);
            echo json_encode(['error' => 'Die Startseite (Home) kann nicht gelöscht werden.']);
            exit;
        }
        
        $filepath = DATA_DIR . '/' . $project . '/_wiki/' . $page . '.md';
        if (!file_exists($filepath)) {
            http_response_code(404);
            echo json_encode(['error' => 'Seite nicht gefunden.']);
            exit;
        }
        
        if (unlink($filepath)) {
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Fehler beim Löschen der Wiki-Seite.']);
        }
        break;

    case 'list_tasks':
        $show_archived = ($_GET['show_archived'] ?? 'false') === 'true';
        $all_tasks = get_all_tasks_recursive(DATA_DIR);
        $filtered = [];
        foreach ($all_tasks as $t) {
            $is_archived = isset($t['frontmatter']['archived']) && ($t['frontmatter']['archived'] === true || $t['frontmatter']['archived'] === 'true');
            if ($show_archived) {
                if ($is_archived) {
                    $filtered[] = $t;
                }
            } else {
                if (!$is_archived) {
                    $filtered[] = $t;
                }
            }
        }
        echo json_encode(['tasks' => $filtered]);
        break;

    case 'archive_task':
        $role = get_user_role_from_header();
        if ($role !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Nur Administratoren (admin) duerfen Aufgaben archivieren.']);
            exit;
        }
        
        $task_id = trim($input['id'] ?? '');
        $project = trim($input['project'] ?? '');
        
        if (empty($task_id) || empty($project)) {
            http_response_code(400);
            echo json_encode(['error' => 'Task ID und Projektname sind erforderlich.']);
            exit;
        }
        
        $filepath = DATA_DIR . '/' . $project . '/' . $task_id . '.md';
        if (!file_exists($filepath)) {
            http_response_code(404);
            echo json_encode(['error' => 'Aufgabe nicht gefunden.']);
            exit;
        }
        
        $parsed = parse_md_task($filepath);
        if (!$parsed) {
            http_response_code(500);
            echo json_encode(['error' => 'Fehler beim Parsen der Aufgabe.']);
            exit;
        }
        
        $fm = $parsed['frontmatter'];
        if ($fm['status'] !== 'done') {
            http_response_code(400);
            echo json_encode(['error' => 'Nur erledigte Aufgaben können archiviert werden.']);
            exit;
        }
        
        $fm['archived'] = true;
        
        $subtasks_raw = addslashes(json_encode($fm['subtasks']));
        $fm['subtasks'] = $subtasks_raw;
        
        if (save_md_task($filepath, $fm, $parsed['body'])) {
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Fehler beim Speichern der archivierten Aufgabe.']);
        }
        break;

    case 'save_task':
        $project = trim($input['project'] ?? '100001_Posteingang');
        $title = trim($input['title'] ?? '');
        $body = trim($input['body'] ?? '');
        $status = trim($input['status'] ?? 'todo');
        $priority = trim($input['priority'] ?? 'medium');
        $due_date = trim($input['due_date'] ?? '');
        $assignee_user = trim($input['assignee_user'] ?? '');
        $assignee_team = trim($input['assignee_team'] ?? '');
        $assignee_users = trim($input['assignee_users'] ?? '');
        $assignee_teams = trim($input['assignee_teams'] ?? '');
        $planned_hours = isset($input['planned_hours']) ? (float)$input['planned_hours'] : 0.0;
        $spent_hours = isset($input['spent_hours']) ? (float)$input['spent_hours'] : 0.0;
        $timer_start = trim($input['timer_start'] ?? '');
        $user_id = trim($input['user_id'] ?? '');
        $work_log_description = trim($input['work_log_description'] ?? '');
        
        // Handle subtasks parsing/encoding
        $subtasks = $input['subtasks'] ?? [];
        $subtasks_raw = addslashes(json_encode($subtasks));
        
        $id = trim($input['id'] ?? '');
 
        if (empty($title)) {
            http_response_code(400);
            echo json_encode(['error' => 'Title is required']);
            exit;
        }
 
        // Determine filename
        if (empty($id)) {
            $id = slugify($title) . '-' . uniqid();
        }
 
        $filename = $id . '.md';
        $filepath = DATA_DIR . '/' . $project . '/' . $filename;
 
        // Get old assignee and spent hours values before updating
        $old_assignee_user = '';
        $old_assignee_team = '';
        $old_assignee_users = '';
        $old_assignee_teams = '';
        $old_spent_hours = 0.0;
        $old_filepath = DATA_DIR . '/' . (!empty($input['old_project']) ? $input['old_project'] : $project) . '/' . $filename;
        if (file_exists($old_filepath)) {
            $old_task = parse_md_task($old_filepath);
            if ($old_task) {
                $old_assignee_user = $old_task['frontmatter']['assignee_user'] ?? '';
                $old_assignee_team = $old_task['frontmatter']['assignee_team'] ?? '';
                $old_assignee_users = $old_task['frontmatter']['assignee_users'] ?? '';
                $old_assignee_teams = $old_task['frontmatter']['assignee_teams'] ?? '';
                $old_spent_hours = (float)($old_task['frontmatter']['spent_hours'] ?? 0.0);
            }
        }
        
        // Log work time if spent hours increased
        if ($spent_hours > $old_spent_hours && !empty($user_id)) {
            log_work_time($user_id, $id, $project, $spent_hours - $old_spent_hours, $work_log_description);
        }
 
        // If project changed, check and delete old file
        $old_project = trim($input['old_project'] ?? '');
        if (!empty($old_project) && $old_project !== $project) {
            $old_filepath = DATA_DIR . '/' . $old_project . '/' . $filename;
            if (file_exists($old_filepath)) {
                unlink($old_filepath);
            }
        }
 
        $frontmatter = [
            'title' => $title,
            'status' => $status,
            'priority' => $priority,
            'due_date' => $due_date,
            'assignee_user' => $assignee_user,
            'assignee_team' => $assignee_team,
            'assignee_users' => $assignee_users,
            'assignee_teams' => $assignee_teams,
            'subtasks' => $subtasks_raw,
            'planned_hours' => $planned_hours,
            'spent_hours' => $spent_hours,
            'timer_start' => $timer_start,
            'created_at' => $input['created_at'] ?? date('Y-m-d H:i:s')
        ];
 
        if (save_md_task($filepath, $frontmatter, $body)) {
            // Trigger assignment notifications if assignee changed
            if (!empty($assignee_user) && $assignee_user !== $old_assignee_user) {
                add_notification($assignee_user, "Dir wurde die Aufgabe \"$title\" im Projekt \"$project\" zugewiesen.", 'assignment', $project, $id);
            }
            if (!empty($assignee_team) && $assignee_team !== $old_assignee_team) {
                $teams_list = get_teams();
                foreach ($teams_list as $t) {
                    if ($t['id'] === $assignee_team) {
                        foreach ($t['members'] as $mem_id) {
                            add_notification($mem_id, "Deinem Team wurde die Aufgabe \"$title\" im Projekt \"$project\" zugewiesen.", 'assignment', $project, $id);
                        }
                    }
                }
            }
            
            // Multiple assignees notifications
            $assigned_user_ids = !empty($assignee_users) ? explode(',', $assignee_users) : [];
            $old_assigned_user_ids = !empty($old_assignee_users) ? explode(',', $old_assignee_users) : [];
            foreach ($assigned_user_ids as $uid) {
                if (!in_array($uid, $old_assigned_user_ids)) {
                    add_notification($uid, "Dir wurde die Aufgabe \"$title\" im Projekt \"$project\" zugewiesen.", 'assignment', $project, $id);
                }
            }
            
            $assigned_team_ids = !empty($assignee_teams) ? explode(',', $assignee_teams) : [];
            $old_assigned_team_ids = !empty($old_assignee_teams) ? explode(',', $old_assignee_teams) : [];
            foreach ($assigned_team_ids as $tid_item) {
                if (!in_array($tid_item, $old_assigned_team_ids)) {
                    $teams_list = get_teams();
                    foreach ($teams_list as $t_item) {
                        if ($t_item['id'] === $tid_item) {
                            foreach ($t_item['members'] as $member_id) {
                                add_notification($member_id, "Deinem Team wurde die Aufgabe \"$title\" im Projekt \"$project\" zugewiesen.", 'assignment', $project, $id);
                            }
                        }
                    }
                }
            }
            echo json_encode([
                'success' => true,
                'task' => [
                    'id' => $id,
                    'project' => $project,
                    'frontmatter' => [
                        'title' => $title,
                        'status' => $status,
                        'priority' => $priority,
                        'due_date' => $due_date,
                        'assignee_user' => $assignee_user,
                        'assignee_team' => $assignee_team,
                        'assignee_users' => $assignee_users,
                        'assignee_teams' => $assignee_teams,
                        'subtasks' => $subtasks,
                        'planned_hours' => $planned_hours,
                        'spent_hours' => $spent_hours,
                        'timer_start' => $timer_start,
                        'created_at' => $frontmatter['created_at']
                    ],
                    'body' => $body
                ]
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to save task']);
        }
        break;

    case 'delete_task':
        $project = trim($input['project'] ?? '');
        $id = trim($input['id'] ?? '');
        
        if (empty($project) || empty($id)) {
            http_response_code(400);
            echo json_encode(['error' => 'Project and ID are required']);
            exit;
        }

        $filepath = DATA_DIR . '/' . $project . '/' . $id . '.md';
        if (file_exists($filepath)) {
            if (unlink($filepath)) {
                echo json_encode(['success' => true]);
            } else {
                http_response_code(500);
                echo json_encode(['error' => 'Failed to delete task file']);
            }
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'Task not found']);
        }
        break;

    case 'create_project':
        $name = trim($input['name'] ?? '');
        if (empty($name)) {
            http_response_code(400);
            echo json_encode(['error' => 'Project name is required']);
            exit;
        }
        
        $name = preg_replace('/[^a-zA-Z0-9_\-\/ ]/', '', $name);
        $dir = DATA_DIR . '/' . $name;
        
        if (is_dir($dir)) {
            http_response_code(400);
            echo json_encode(['error' => 'Project already exists']);
            exit;
        }
        
        if (mkdir($dir, 0777, true)) {
            echo json_encode(['success' => true, 'project' => $name]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to create project directory']);
        }
        break;

    case 'get_task_comments':
        $project = trim($_GET['project'] ?? '');
        $task_id = trim($_GET['task_id'] ?? '');
        if (empty($project) || empty($task_id)) {
            http_response_code(400);
            echo json_encode(['error' => 'Project and Task ID are required']);
            exit;
        }
        echo json_encode(['comments' => get_task_comments($project, $task_id)]);
        break;

    case 'add_task_comment':
        $project = trim($input['project'] ?? '');
        $task_id = trim($input['task_id'] ?? '');
        $task_title = trim($input['task_title'] ?? '');
        $author_id = trim($input['author_id'] ?? '');
        $text = trim($input['text'] ?? '');

        if (empty($project) || empty($task_id) || empty($author_id) || empty($text)) {
            http_response_code(400);
            echo json_encode(['error' => 'Project, Task ID, Author and Text are required']);
            exit;
        }

        $task_comments = get_task_comments($project, $task_id);
        $new_comment = [
            'id' => 'tcomm_' . uniqid() . '_' . rand(100, 999),
            'author_id' => $author_id,
            'text' => $text,
            'created_at' => date('Y-m-d H:i:s')
        ];
        $task_comments[] = $new_comment;
        save_task_comments($project, $task_id, $task_comments);

        // Parse mentions e.g. @u_luis or @Luis and send notifications
        preg_match_all('/@([a-zA-Z0-9_\-]+)/', $text, $matches);
        $mentioned_users = array_unique($matches[1]);
        $users_list = get_users();
        $valid_user_ids = array_column($users_list, 'id');
        
        $author_name = $author_id;
        foreach ($users_list as $u) {
            if ($u['id'] === $author_id) {
                $author_name = $u['name'];
                break;
            }
        }

        foreach ($mentioned_users as $uname) {
            $matched_user_id = '';
            if (in_array($uname, $valid_user_ids)) {
                $matched_user_id = $uname;
            } else {
                foreach ($users_list as $u) {
                    if (strcasecmp($u['name'], $uname) === 0) {
                        $matched_user_id = $u['id'];
                        break;
                    }
                }
            }
            
            if ($matched_user_id && $matched_user_id !== $author_id) {
                $task_display_title = $task_title ?: $task_id;
                add_notification(
                    $matched_user_id, 
                    "$author_name hat dich in der Aufgabe \"$task_display_title\" markiert: \"$text\"", 
                    'mention',
                    $project,
                    $task_id
                );
            }
        }

        echo json_encode(['success' => true, 'comment' => $new_comment]);
        break;

    case 'get_comments':
        $project = trim($_GET['project'] ?? '');
        if (empty($project)) {
            http_response_code(400);
            echo json_encode(['error' => 'Project is required']);
            exit;
        }
        echo json_encode(['comments' => get_comments($project)]);
        break;

    case 'add_comment':
        $project = trim($input['project'] ?? '');
        $author_id = trim($input['author_id'] ?? '');
        $text = trim($input['text'] ?? '');

        if (empty($project) || empty($author_id) || empty($text)) {
            http_response_code(400);
            echo json_encode(['error' => 'Project, Author and Text are required']);
            exit;
        }

        $comments = get_comments($project);
        $new_comment = [
            'id' => 'comm_' . uniqid() . '_' . rand(100, 999),
            'author_id' => $author_id,
            'text' => $text,
            'created_at' => date('Y-m-d H:i:s')
        ];
        $comments[] = $new_comment;
        save_comments($project, $comments);

        // Parse mentions e.g. @u_luis or @Luis and send notifications
        preg_match_all('/@([a-zA-Z0-9_\-]+)/', $text, $matches);
        $mentioned_users = array_unique($matches[1]);
        $users_list = get_users();
        $valid_user_ids = array_column($users_list, 'id');
        
        $author_name = $author_id;
        foreach ($users_list as $u) {
            if ($u['id'] === $author_id) {
                $author_name = $u['name'];
                break;
            }
        }

        foreach ($mentioned_users as $uname) {
            $matched_user_id = '';
            if (in_array($uname, $valid_user_ids)) {
                $matched_user_id = $uname;
            } else {
                foreach ($users_list as $u) {
                    if (strcasecmp($u['name'], $uname) === 0) {
                        $matched_user_id = $u['id'];
                        break;
                    }
                }
            }
            
            if ($matched_user_id && $matched_user_id !== $author_id) {
                add_notification(
                    $matched_user_id, 
                    "$author_name hat dich im Projekt \"$project\" markiert: \"$text\"", 
                    'mention'
                );
            }
        }

        echo json_encode(['success' => true, 'comment' => $new_comment]);
        break;

    case 'get_notifications':
        $user_id = trim($_GET['user_id'] ?? '');
        if (empty($user_id)) {
            http_response_code(400);
            echo json_encode(['error' => 'User ID is required']);
            exit;
        }
        $notifs = get_all_notifications();
        $user_notifs = array_filter($notifs, function($n) use ($user_id) {
            return $n['user_id'] === $user_id;
        });
        // Sort newest first
        usort($user_notifs, function($a, $b) {
            return strcmp($b['created_at'], $a['created_at']);
        });
        echo json_encode(['notifications' => array_values($user_notifs)]);
        break;

    case 'clear_notifications':
        $user_id = trim($input['user_id'] ?? '');
        if (empty($user_id)) {
            http_response_code(400);
            echo json_encode(['error' => 'User ID is required']);
            exit;
        }
        $notifs = get_all_notifications();
        foreach ($notifs as &$n) {
            if ($n['user_id'] === $user_id) {
                $n['read'] = true;
            }
        }
        save_all_notifications($notifs);
        echo json_encode(['success' => true]);
        break;

    // Users administration endpoints
    case 'list_users':
        $users = get_users();
        // Strip encrypted passwords for safety in user lists
        foreach ($users as &$u) {
            unset($u['password_encrypted']);
        }
        echo json_encode(['users' => $users]);
        break;

    case 'login':
        $username = trim($input['username'] ?? '');
        $password = trim($input['password'] ?? '');

        if (empty($username) || empty($password)) {
            http_response_code(400);
            echo json_encode(['error' => 'Username/Email und Passwort sind erforderlich.']);
            exit;
        }

        $users = get_users();
        $matched_user = null;

        foreach ($users as $u) {
            if (strcasecmp($u['id'], $username) === 0 || strcasecmp($u['email'], $username) === 0 || strcasecmp($u['name'], $username) === 0) {
                $matched_user = $u;
                break;
            }
        }

        if (!$matched_user) {
            http_response_code(401);
            echo json_encode(['error' => 'Benutzer wurde nicht gefunden.']);
            exit;
        }

        // Verify password
        $stored_encrypted = $matched_user['password_encrypted'] ?? '';
        $decrypted = decrypt_password($stored_encrypted);

        // Fallback: If no password is set yet (migration state), let them in if password matches user ID or is empty
        $login_ok = false;
        if (empty($stored_encrypted)) {
            $login_ok = true; // Let them log in first time to set password
        } elseif ($decrypted === $password) {
            $login_ok = true;
        }

        if ($login_ok) {
            unset($matched_user['password_encrypted']);
            // Generate a simple token containing the user ID for simplicity
            $token = base64_encode(json_encode(['user_id' => $matched_user['id'], 'role' => $matched_user['role'], 'exp' => time() + 86400]));
            echo json_encode([
                'success' => true,
                'user' => $matched_user,
                'pb_token' => $token
            ]);
        } else {
            http_response_code(401);
            echo json_encode(['error' => 'Ungueltiges Passwort. Bitte versuchen Sie es erneut.']);
        }
        break;

    case 'change_password':
        $user_id = get_user_role_from_header(); // This retrieves user ID or role, let's explicitly get the X-User-Id header:
        if (isset($_SERVER['HTTP_X_USER_ID'])) {
            $user_id = $_SERVER['HTTP_X_USER_ID'];
        }
        $old_pass = $input['old_password'] ?? '';
        $new_pass = $input['new_password'] ?? '';

        if (empty($user_id) || empty($new_pass)) {
            http_response_code(400);
            echo json_encode(['error' => 'Benutzer-ID und neues Passwort sind erforderlich.']);
            exit;
        }

        $users = get_users();
        $updated = false;
        foreach ($users as &$u) {
            if ($u['id'] === $user_id) {
                $stored_encrypted = $u['password_encrypted'] ?? '';
                $decrypted = decrypt_password($stored_encrypted);
                if (!empty($stored_encrypted) && $decrypted !== $old_pass) {
                    http_response_code(400);
                    echo json_encode(['error' => 'Das alte Passwort ist nicht korrekt.']);
                    exit;
                }
                $u['password_encrypted'] = encrypt_password($new_pass);
                $updated = true;
                break;
            }
        }

        if ($updated && save_users($users)) {
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Konnte das Passwort nicht speichern.']);
        }
        break;

    case 'save_user':
        $id = trim($input['id'] ?? '');
        $name = trim($input['name'] ?? '');
        $role = trim($input['role'] ?? 'user');
        $email = trim($input['email'] ?? '');
        $password = trim($input['password'] ?? '');

        if (empty($name)) {
            http_response_code(400);
            echo json_encode(['error' => 'User Name is required']);
            exit;
        }

        $users = get_users();
        
        if (empty($id)) {
            $id = 'u_' . slugify($name) . '_' . uniqid();
            $new_user = [
                'id' => $id,
                'name' => $name,
                'role' => $role,
                'email' => $email,
                'password_encrypted' => encrypt_password($password ? $password : 'start123')
            ];
            $users[] = $new_user;
        } else {
            foreach ($users as &$user) {
                if ($user['id'] === $id) {
                    $user['name'] = $name;
                    $user['role'] = $role;
                    $user['email'] = $email;
                    if (!empty($password)) {
                        $user['password_encrypted'] = encrypt_password($password);
                    }
                    break;
                }
            }
        }

        if (save_users($users)) {
            echo json_encode(['success' => true, 'user' => ['id' => $id, 'name' => $name, 'role' => $role, 'email' => $email]]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to save user']);
        }
        break;

    case 'delete_user':
        $id = trim($input['id'] ?? '');
        if (empty($id)) {
            http_response_code(400);
            echo json_encode(['error' => 'User ID is required']);
            exit;
        }

        $users = get_users();
        $filtered = array_filter($users, function($u) use ($id) {
            return $u['id'] !== $id;
        });

        if (save_users(array_values($filtered))) {
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to delete user']);
        }
        break;

    // Teams administration endpoints
    case 'list_teams':
        echo json_encode(['teams' => get_teams()]);
        break;

    case 'save_team':
        $id = trim($input['id'] ?? '');
        $name = trim($input['name'] ?? '');
        $members = $input['members'] ?? [];

        if (empty($name)) {
            http_response_code(400);
            echo json_encode(['error' => 'Team Name is required']);
            exit;
        }

        $teams = get_teams();

        if (empty($id)) {
            $id = 't_' . slugify($name) . '_' . uniqid();
            $teams[] = [
                'id' => $id,
                'name' => $name,
                'members' => $members
            ];
        } else {
            foreach ($teams as &$team) {
                if ($team['id'] === $id) {
                    $team['name'] = $name;
                    $team['members'] = $members;
                    break;
                }
            }
        }

        if (save_teams($teams)) {
            echo json_encode(['success' => true, 'team' => ['id' => $id, 'name' => $name, 'members' => $members]]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to save team']);
        }
        break;

    case 'delete_team':
        $id = trim($input['id'] ?? '');
        if (empty($id)) {
            http_response_code(400);
            echo json_encode(['error' => 'Team ID is required']);
            exit;
        }

        $teams = get_teams();
        $filtered = array_filter($teams, function($t) use ($id) {
            return $t['id'] !== $id;
        });

        if (save_teams(array_values($filtered))) {
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to delete team']);
        }
        break;

    case 'list_emails':
        $emails_file = dirname(__DIR__) . '/data/mock_emails.json';
        if (file_exists($emails_file)) {
            echo file_get_contents($emails_file);
        } else {
            echo json_encode([]);
        }
        break;

    case 'archive_email':
        $email_id = $input['id'] ?? $input['emailId'] ?? $_GET['id'] ?? '';
        if (empty($email_id)) {
            http_response_code(400);
            echo json_encode(['error' => 'Email ID is required']);
            exit;
        }
        $emails_file = dirname(__DIR__) . '/data/mock_emails.json';
        if (file_exists($emails_file)) {
            $emails = json_decode(file_get_contents($emails_file), true) ?? [];
            $filtered = array_filter($emails, function($e) use ($email_id) {
                return $e['id'] !== $email_id;
            });
            file_put_contents($emails_file, json_encode(array_values($filtered), JSON_PRETTY_PRINT));
            echo json_encode(['success' => true]);
        } else {
            http_response_code(404);
            echo json_encode(['error' => 'Emails file not found']);
        }
        break;

    case 'bulk_create_tasks':
        $project = trim($input['project'] ?? '100001_Posteingang');
        $tasks_raw = $input['tasks'] ?? '';
        
        $status = trim($input['status'] ?? 'todo');
        if (empty($status)) $status = 'todo';
        $priority = trim($input['priority'] ?? 'medium');
        if (empty($priority)) $priority = 'medium';
        $due_date = trim($input['due_date'] ?? '');
        $assignee_user = trim($input['assignee_user'] ?? '');
        $assignee_team = trim($input['assignee_team'] ?? '');
        
        $task_titles = [];
        if (is_array($tasks_raw)) {
            $task_titles = $tasks_raw;
        } else {
            $lines = explode("\n", $tasks_raw);
            foreach ($lines as $line) {
                $line = trim($line);
                if (!empty($line)) {
                    $task_titles[] = $line;
                }
            }
        }
        
        if (empty($task_titles)) {
            http_response_code(400);
            echo json_encode(['error' => 'No tasks provided']);
            exit;
        }
        
        $created_count = 0;
        $created_tasks = [];
        foreach ($task_titles as $title) {
            $id = slugify($title) . '-' . uniqid();
            $filename = $id . '.md';
            $filepath = DATA_DIR . '/' . $project . '/' . $filename;
            
            $frontmatter = [
                'title' => $title,
                'status' => $status,
                'priority' => $priority,
                'due_date' => $due_date,
                'assignee_user' => $assignee_user,
                'assignee_team' => $assignee_team,
                'subtasks' => addslashes('[]'),
                'planned_hours' => 0.0,
                'spent_hours' => 0.0,
                'timer_start' => '',
                'created_at' => date('Y-m-d H:i:s')
            ];
            
            if (save_md_task($filepath, $frontmatter, "Erstellt via Bulk-Import.")) {
                $created_count++;
                $created_tasks[] = ['id' => $id, 'title' => $title];
                
                // Trigger assignment notifications if assignee specified
                if (!empty($assignee_user)) {
                    add_notification($assignee_user, "Dir wurde die Aufgabe \"$title\" im Projekt \"$project\" zugewiesen.", 'assignment', $project, $id);
                }
                if (!empty($assignee_team)) {
                    $teams_list = get_teams();
                    foreach ($teams_list as $t) {
                        if ($t['id'] === $assignee_team) {
                            foreach ($t['members'] as $mem_id) {
                                add_notification($mem_id, "Deinem Team wurde die Aufgabe \"$title\" im Projekt \"$project\" zugewiesen.", 'assignment', $project, $id);
                            }
                        }
                    }
                }
            }
        }
        
        echo json_encode(['success' => true, 'count' => $created_count, 'tasks' => $created_tasks]);
        break;

    case 'quick_create_task':
        $project = trim($input['project'] ?? $_GET['project'] ?? '100001_Posteingang');
        $title = trim($input['title'] ?? $_GET['title'] ?? '');
        $body = trim($input['body'] ?? $_GET['body'] ?? 'Erstellt via Quick API.');
        $status = trim($input['status'] ?? $_GET['status'] ?? 'todo');
        if (empty($status)) $status = 'todo';
        $priority = trim($input['priority'] ?? $_GET['priority'] ?? 'medium');
        if (empty($priority)) $priority = 'medium';
        $due_date = trim($input['due_date'] ?? $_GET['due_date'] ?? '');
        $assignee_user = trim($input['assignee_user'] ?? $_GET['assignee_user'] ?? '');
        $assignee_team = trim($input['assignee_team'] ?? $_GET['assignee_team'] ?? '');
        
        if (empty($title)) {
            http_response_code(400);
            echo json_encode(['error' => 'Title is required']);
            exit;
        }
        
        $id = slugify($title) . '-' . uniqid();
        $filename = $id . '.md';
        $filepath = DATA_DIR . '/' . $project . '/' . $filename;
        
        $frontmatter = [
            'title' => $title,
            'status' => $status,
            'priority' => $priority,
            'due_date' => $due_date,
            'assignee_user' => $assignee_user,
            'assignee_team' => $assignee_team,
            'subtasks' => addslashes('[]'),
            'planned_hours' => 0.0,
            'spent_hours' => 0.0,
            'timer_start' => '',
            'created_at' => date('Y-m-d H:i:s')
        ];
        
        if (save_md_task($filepath, $frontmatter, $body)) {
            if (!empty($assignee_user)) {
                add_notification($assignee_user, "Dir wurde die Aufgabe \"$title\" im Projekt \"$project\" zugewiesen.", 'assignment', $project, $id);
            }
            if (!empty($assignee_team)) {
                $teams_list = get_teams();
                foreach ($teams_list as $t) {
                    if ($t['id'] === $assignee_team) {
                        foreach ($t['members'] as $mem_id) {
                            add_notification($mem_id, "Deinem Team wurde die Aufgabe \"$title\" im Projekt \"$project\" zugewiesen.", 'assignment', $project, $id);
                        }
                    }
                }
            }
            echo json_encode(['success' => true, 'task' => ['id' => $id, 'title' => $title, 'project' => $project]]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Failed to save task']);
        }
        break;

    case 'bulk_move_tasks':
        $task_ids = $input['task_ids'] ?? [];
        $target_project = trim($input['target_project'] ?? '');
        
        if (empty($task_ids) || empty($target_project)) {
            http_response_code(400);
            echo json_encode(['error' => 'Task IDs and target project are required']);
            exit;
        }
        
        $moved_count = 0;
        $all_tasks = get_all_tasks_recursive(DATA_DIR);
        
        foreach ($task_ids as $tid) {
            foreach ($all_tasks as $t) {
                if ($t['id'] === $tid) {
                    $old_project = $t['project'];
                    if ($old_project === $target_project) continue;
                    
                    $old_filepath = DATA_DIR . '/' . $old_project . '/' . $tid . '.md';
                    $new_filepath = DATA_DIR . '/' . $target_project . '/' . $tid . '.md';
                    
                    if (file_exists($old_filepath)) {
                        $target_dir = dirname($new_filepath);
                        if (!is_dir($target_dir)) {
                            mkdir($target_dir, 0777, true);
                        }
                        if (rename($old_filepath, $new_filepath)) {
                            $moved_count++;
                        }
                    }
                }
            }
        }
        echo json_encode(['success' => true, 'count' => $moved_count]);
        break;

    case 'bulk_copy_tasks':
        $task_ids = $input['task_ids'] ?? [];
        $target_project = trim($input['target_project'] ?? '');
        
        if (empty($task_ids) || empty($target_project)) {
            http_response_code(400);
            echo json_encode(['error' => 'Task IDs and target project are required']);
            exit;
        }
        
        $copied_count = 0;
        $all_tasks = get_all_tasks_recursive(DATA_DIR);
        
        foreach ($task_ids as $tid) {
            foreach ($all_tasks as $t) {
                if ($t['id'] === $tid) {
                    $old_project = $t['project'];
                    $old_filepath = DATA_DIR . '/' . $old_project . '/' . $tid . '.md';
                    $new_id = slugify($t['frontmatter']['title']) . '-' . uniqid();
                    $new_filepath = DATA_DIR . '/' . $target_project . '/' . $new_id . '.md';
                    
                    if (file_exists($old_filepath)) {
                        $target_dir = dirname($new_filepath);
                        if (!is_dir($target_dir)) {
                            mkdir($target_dir, 0777, true);
                        }
                        
                        $parsed = parse_md_task($old_filepath);
                        if ($parsed) {
                            $fm = $parsed['frontmatter'];
                            $fm['title'] = $fm['title'] . ' (Kopie)';
                            $subtasks_raw = addslashes(json_encode($fm['subtasks']));
                            $fm['subtasks'] = $subtasks_raw;
                            
                            if (save_md_task($new_filepath, $fm, $parsed['body'])) {
                                $copied_count++;
                            }
                        }
                    }
                }
            }
        }
        echo json_encode(['success' => true, 'count' => $copied_count]);
        break;

    case 'bulk_update_tasks':
        $task_ids = $input['task_ids'] ?? [];
        $updates = $input['updates'] ?? [];
        
        if (empty($task_ids) || empty($updates)) {
            http_response_code(400);
            echo json_encode(['error' => 'Task IDs and updates are required']);
            exit;
        }
        
        $updated_count = 0;
        $all_tasks = get_all_tasks_recursive(DATA_DIR);
        
        foreach ($task_ids as $tid) {
            foreach ($all_tasks as $t) {
                if ($t['id'] === $tid) {
                    $project = $t['project'];
                    $filepath = DATA_DIR . '/' . $project . '/' . $tid . '.md';
                    
                    if (file_exists($filepath)) {
                        $parsed = parse_md_task($filepath);
                        if ($parsed) {
                            $fm = $parsed['frontmatter'];
                            
                            if (array_key_exists('assignee_user', $updates)) {
                                $fm['assignee_user'] = $updates['assignee_user'];
                                $fm['assignee_team'] = '';
                            }
                            if (array_key_exists('assignee_team', $updates)) {
                                $fm['assignee_team'] = $updates['assignee_team'];
                                $fm['assignee_user'] = '';
                            }
                            if (array_key_exists('status', $updates)) {
                                $fm['status'] = $updates['status'];
                            }
                            if (array_key_exists('priority', $updates)) {
                                $fm['priority'] = $updates['priority'];
                            }
                            if (array_key_exists('due_date', $updates)) {
                                $fm['due_date'] = $updates['due_date'];
                            }
                            if (array_key_exists('planned_hours', $updates)) {
                                $fm['planned_hours'] = (float)$updates['planned_hours'];
                            }
                            if (array_key_exists('archived', $updates)) {
                                $role = get_user_role_from_header();
                                if ($role === 'admin' && $fm['status'] === 'done') {
                                    $fm['archived'] = (bool)$updates['archived'];
                                }
                            }
                            
                            $subtasks_raw = addslashes(json_encode($fm['subtasks']));
                            $fm['subtasks'] = $subtasks_raw;
                            
                            if (save_md_task($filepath, $fm, $parsed['body'])) {
                                $updated_count++;
                                
                                // Send notifications if assignees updated
                                if (!empty($updates['assignee_user'])) {
                                    add_notification($updates['assignee_user'], "Dir wurde die Aufgabe \"" . $fm['title'] . "\" per Massenbearbeitung zugewiesen.", 'assignment', $project, $tid);
                                }
                                if (!empty($updates['assignee_team'])) {
                                    $teams_list = get_teams();
                                    foreach ($teams_list as $t_item) {
                                        if ($t_item['id'] === $updates['assignee_team']) {
                                            foreach ($t_item['members'] as $mem_id) {
                                                add_notification($mem_id, "Deinem Team wurde die Aufgabe \"" . $fm['title'] . "\" per Massenbearbeitung zugewiesen.", 'assignment', $project, $tid);
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
        echo json_encode(['success' => true, 'count' => $updated_count]);
        break;

    case 'get_project_work_log':
        // Returns all work log entries for a given project (admin sees all, user sees own)
        $project = trim($_GET['project'] ?? '');
        $requesting_role = get_user_role_from_header();
        $requesting_user_id = trim($_SERVER['HTTP_X_USER_ID'] ?? '');
        if (empty($project)) {
            http_response_code(400);
            echo json_encode(['error' => 'project is required']);
            exit;
        }
        $log = [];
        if (file_exists(WORK_LOG_FILE)) {
            $log = json_decode(file_get_contents(WORK_LOG_FILE), true) ?? [];
        }
        $filtered = array_values(array_filter($log, function($entry) use ($project, $requesting_role, $requesting_user_id) {
            $match = $entry['project'] === $project;
            if ($requesting_role !== 'admin') {
                $match = $match && $entry['user_id'] === $requesting_user_id;
            }
            return $match;
        }));
        echo json_encode(['work_log' => $filtered]);
        break;

    case 'get_task_work_log':
        // Returns all work log entries for a specific task
        $task_id = trim($_GET['task_id'] ?? '');
        $requesting_role2 = get_user_role_from_header();
        $requesting_user_id2 = trim($_SERVER['HTTP_X_USER_ID'] ?? '');
        if (empty($task_id)) {
            http_response_code(400);
            echo json_encode(['error' => 'task_id is required']);
            exit;
        }
        $log2 = [];
        if (file_exists(WORK_LOG_FILE)) {
            $log2 = json_decode(file_get_contents(WORK_LOG_FILE), true) ?? [];
        }
        $task_filtered = array_values(array_filter($log2, function($entry) use ($task_id, $requesting_role2, $requesting_user_id2) {
            $match = $entry['task_id'] === $task_id;
            if ($requesting_role2 !== 'admin') {
                $match = $match && $entry['user_id'] === $requesting_user_id2;
            }
            return $match;
        }));
        echo json_encode(['work_log' => $task_filtered]);
        break;

    case 'edit_work_log':
        // Safe check for write permission
        $role_check = get_user_role_from_header();
        $user_id_check = trim($_SERVER['HTTP_X_USER_ID'] ?? '');
        $log_id = trim($input['id'] ?? '');
        $new_hours = (float)($input['hours'] ?? 0.0);
        $new_description = trim($input['description'] ?? '');

        if (empty($log_id)) {
            http_response_code(400);
            echo json_encode(['error' => 'Log ID is required']);
            exit;
        }

        $log = [];
        if (file_exists(WORK_LOG_FILE)) {
            $log = json_decode(file_get_contents(WORK_LOG_FILE), true) ?? [];
        }

        $entry_found = false;
        $diff_hours = 0.0;
        $target_task_id = '';
        $target_project = '';

        foreach ($log as &$entry) {
            if ($entry['id'] === $log_id) {
                // Check if user is owner or admin
                if ($role_check !== 'admin' && $entry['user_id'] !== $user_id_check) {
                    http_response_code(403);
                    echo json_encode(['error' => 'Sie sind nicht berechtigt, diesen Eintrag zu bearbeiten.']);
                    exit;
                }
                $diff_hours = $new_hours - (float)$entry['hours'];
                $entry['hours'] = $new_hours;
                $entry['description'] = $new_description;
                $target_task_id = $entry['task_id'];
                $target_project = $entry['project'];
                $entry_found = true;
                break;
            }
        }

        if (!$entry_found) {
            http_response_code(404);
            echo json_encode(['error' => 'Arbeitszeiteintrag nicht gefunden.']);
            exit;
        }

        // Save work log json
        if (file_put_contents(WORK_LOG_FILE, json_encode($log, JSON_PRETTY_PRINT)) !== false) {
            // Sync with task frontmatter
            if (!empty($target_task_id) && !empty($target_project)) {
                // Find and load task
                $task_dir = DATA_DIR . '/' . $target_project;
                $task_file = $task_dir . '/' . $target_task_id . '.md';
                if (file_exists($task_file)) {
                    $parsed = parse_md_task($task_file);
                    if ($parsed) {
                        $fm = $parsed['frontmatter'];
                        $fm['spent_hours'] = max(0.0, (float)($fm['spent_hours'] ?? 0.0) + $diff_hours);
                        save_md_task($task_file, $fm, $parsed['body']);
                    }
                }
            }
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => 'Fehler beim Speichern des Zeiteintrags.']);
        }
        break;

    case 'get_all_work_log':
        // Admin: all entries; user: own entries only
        $requesting_role3 = get_user_role_from_header();
        $requesting_user_id3 = trim($_SERVER['HTTP_X_USER_ID'] ?? '');
        $log3 = [];
        if (file_exists(WORK_LOG_FILE)) {
            $log3 = json_decode(file_get_contents(WORK_LOG_FILE), true) ?? [];
        }
        if ($requesting_role3 !== 'admin') {
            $log3 = array_values(array_filter($log3, function($entry) use ($requesting_user_id3) {
                return $entry['user_id'] === $requesting_user_id3;
            }));
        }
        echo json_encode(['work_log' => array_values($log3)]);
        break;

    case 'get_work_log':
        $user_id = trim($_GET['user_id'] ?? '');
        if (empty($user_id)) {
            http_response_code(400);
            echo json_encode(['error' => 'User ID is required']);
            exit;
        }
        $log = [];
        if (file_exists(dirname(__DIR__) . '/data/work_log.json')) {
            $log = json_decode(file_get_contents(dirname(__DIR__) . '/data/work_log.json'), true) ?? [];
        }
        $user_log = array_values(array_filter($log, function($entry) use ($user_id) {
            return $entry['user_id'] === $user_id;
        }));
        echo json_encode(['work_log' => $user_log]);
        break;

    case 'export_work_logs':
        $role = get_user_role_from_header();
        $user_id = trim($_GET['user_id'] ?? $_SERVER['HTTP_X_USER_ID'] ?? '');
        
        $log = [];
        if (file_exists(dirname(__DIR__) . '/data/work_log.json')) {
            $log = json_decode(file_get_contents(dirname(__DIR__) . '/data/work_log.json'), true) ?? [];
        }
        
        // Admins can export all logs, non-admins can only export their own logs
        if ($role !== 'admin') {
            if (empty($user_id)) {
                http_response_code(403);
                echo json_encode(['error' => 'Nicht autorisiert. X-User-Id Header fehlt.']);
                exit;
            }
            $log = array_values(array_filter($log, function($entry) use ($user_id) {
                return $entry['user_id'] === $user_id;
            }));
        }
        
        $format = $_GET['format'] ?? 'json';
        
        if ($format === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename=arbeitszeiten_export.csv');
            
            $output = fopen('php://output', 'w');
            // Write BOM for UTF-8 in Excel
            fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
            
            // Header
            fputcsv($output, ['Mitarbeiter ID', 'Datum', 'Stunden', 'Task ID', 'Projektordner', 'Kommentar']);
            
            foreach ($log as $entry) {
                fputcsv($output, [
                    $entry['user_id'] ?? '',
                    $entry['date'] ?? '',
                    $entry['hours'] ?? '',
                    $entry['task_id'] ?? '',
                    $entry['project'] ?? '',
                    $entry['comment'] ?? ''
                ]);
            }
            fclose($output);
            exit;
        } else {
            echo json_encode(['work_logs' => $log]);
            exit;
        }
        break;

    case 'download_backup':
        $role = get_user_role_from_header();
        if ($role !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Nur Admins duerfen Backups herunterladen.']);
            exit;
        }

        if (!class_exists('ZipArchive')) {
            http_response_code(500);
            echo json_encode(['error' => 'ZipArchive PHP Extension ist nicht installiert.']);
            exit;
        }

        $zip = new ZipArchive();
        $zip_filename = 'backup_' . date('Y-m-d_H-i-s') . '.zip';
        $zip_filepath = tempnam(sys_get_temp_dir(), 'zip');

        if ($zip->open($zip_filepath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            http_response_code(500);
            echo json_encode(['error' => 'Konnte temporaere ZIP-Datei nicht erstellen.']);
            exit;
        }

        $dir_iterator = new RecursiveDirectoryIterator(DATA_DIR);
        $iterator = new RecursiveIteratorIterator($dir_iterator, RecursiveIteratorIterator::SELF_FIRST);

        $added_count = 0;
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'md') {
                $filePath = $file->getRealPath();
                $relativePath = substr($filePath, strlen(DATA_DIR) + 1);
                if (in_array('_wiki', explode('/', $relativePath))) {
                    continue;
                }
                $zip->addFile($filePath, $relativePath);
                $added_count++;
            }
        }

        $zip->close();

        if ($added_count === 0) {
            http_response_code(404);
            echo json_encode(['error' => 'Keine Aufgaben-Dateien (.md) gefunden zum Sichern.']);
            unlink($zip_filepath);
            exit;
        }

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $zip_filename . '"');
        header('Content-Length: ' . filesize($zip_filepath));
        header('Pragma: no-cache');
        header('Expires: 0');
        
        readfile($zip_filepath);
        unlink($zip_filepath);
        exit;
        break;

    default:
        http_response_code(404);
        echo json_encode(['error' => 'Action not found']);
        break;
}
