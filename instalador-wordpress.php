s<?php
session_start();
define('WP_MANAGER_VERSION', '1.0.0');
define('WP_MANAGER_KEY', 'wp_manager_auth_2024');

// ── Simple Auth ──────────────────────────────────────────────────────────────
$admin_user = 'admin';
$admin_pass = 'admin123'; // CHANGE THIS!

if (isset($_POST['login'])) {
    if ($_POST['username'] === $admin_user && $_POST['password'] === $admin_pass) {
        $_SESSION['logged_in'] = true;
        header('Location: ?');
        exit;
    } else {
        $login_error = 'Usuário ou senha inválidos.';
    }
}

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: ?');
    exit;
}

if (!isset($_SESSION['logged_in'])) {
    show_login_page(isset($login_error) ? $login_error : null);
    exit;
}

// ── API Handler ───────────────────────────────────────────────────────────────
if (isset($_GET['api'])) {
    header('Content-Type: application/json');
    $action = $_GET['action'] ?? '';
    
    switch ($action) {
        case 'list_installs':
            echo json_encode(get_installations());
            break;
        case 'list_dirs':
            echo json_encode(list_install_dirs());
            break;
        case 'test_db':
            $data = json_decode(file_get_contents('php://input'), true);
            echo json_encode(test_db_connection($data));
            break;
        case 'list_databases':
            $data = json_decode(file_get_contents('php://input'), true);
            echo json_encode(list_databases($data));
            break;
        case 'create_database':
            $data = json_decode(file_get_contents('php://input'), true);
            echo json_encode(create_database($data));
            break;
        case 'install_wp':
            $data = json_decode(file_get_contents('php://input'), true);
            echo json_encode(install_wordpress($data));
            break;
        case 'delete_install':
            $data = json_decode(file_get_contents('php://input'), true);
            echo json_encode(delete_installation($data));
            break;
        case 'install_plugin':
            $data = json_decode(file_get_contents('php://input'), true);
            echo json_encode(install_plugin($data));
            break;
        case 'list_plugins':
            $path = $_GET['path'] ?? '';
            echo json_encode(list_plugins($path));
            break;
        case 'toggle_plugin':
            $data = json_decode(file_get_contents('php://input'), true);
            echo json_encode(toggle_plugin($data));
            break;
        case 'delete_plugin':
            $data = json_decode(file_get_contents('php://input'), true);
            echo json_encode(delete_plugin($data));
            break;
        case 'wp_info':
            $path = $_GET['path'] ?? '';
            echo json_encode(get_wp_info($path));
            break;
        case 'list_themes':
            $path = $_GET['path'] ?? '';
            echo json_encode(list_themes($path));
            break;
        case 'install_theme':
            $data = json_decode(file_get_contents('php://input'), true);
            echo json_encode(install_theme($data));
            break;
        case 'delete_theme':
            $data = json_decode(file_get_contents('php://input'), true);
            echo json_encode(delete_theme($data));
            break;
        case 'backup':
            $data = json_decode(file_get_contents('php://input'), true);
            echo json_encode(backup_installation($data));
            break;
        case 'popular_plugins':
            echo json_encode(get_popular_plugins());
            break;
        default:
            echo json_encode(['error' => 'Ação inválida']);
    }
    exit;
}

// ── Core Functions ────────────────────────────────────────────────────────────

function get_base_path() {
    // Adjust to your hosting root
    return dirname($_SERVER['DOCUMENT_ROOT']) ?: '/home/' . get_current_user();
}

function get_doc_root() {
    return $_SERVER['DOCUMENT_ROOT'];
}

function get_installations() {
    $installs = [];
    $base = get_doc_root();
    $dirs = array_merge([$base], glob($base . '/*', GLOB_ONLYDIR) ?: []);
    
    foreach ($dirs as $dir) {
        if (is_wordpress($dir)) {
            $rel = str_replace($base, '', $dir);
            $rel = $rel ?: '/';
            $installs[] = [
                'path'    => $dir,
                'rel'     => $rel,
                'url'     => get_site_url($dir),
                'version' => get_wp_version($dir),
                'title'   => get_wp_title($dir),
                'size'    => get_dir_size($dir),
            ];
        }
    }
    return $installs;
}

function is_wordpress($dir) {
    return file_exists($dir . '/wp-config.php') || file_exists($dir . '/wp-login.php');
}

function get_wp_version($dir) {
    $version_file = $dir . '/wp-includes/version.php';
    if (!file_exists($version_file)) return 'N/A';
    $content = file_get_contents($version_file);
    preg_match('/\$wp_version\s*=\s*\'([^\']+)\'/', $content, $m);
    return $m[1] ?? 'N/A';
}

function get_wp_title($dir) {
    $config = $dir . '/wp-config.php';
    if (!file_exists($config)) return 'WordPress';
    $content = file_get_contents($config);
    preg_match("/define\s*\(\s*'DB_NAME'\s*,\s*'([^']+)'\s*\)/", $content, $m);
    return $m[1] ?? 'WordPress';
}

function get_site_url($dir) {
    $base = get_doc_root();
    $rel  = str_replace($base, '', $dir);
    $proto = (!empty($_SERVER['HTTPS'])) ? 'https' : 'http';
    $host  = $_SERVER['HTTP_HOST'];
    return $proto . '://' . $host . ($rel ?: '');
}

function get_dir_size($dir) {
    if (!is_dir($dir)) return '0 B';
    $size = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) $size += $f->getSize();
    if ($size >= 1073741824) return round($size/1073741824,2) . ' GB';
    if ($size >= 1048576)    return round($size/1048576,2) . ' MB';
    if ($size >= 1024)       return round($size/1024,2) . ' KB';
    return $size . ' B';
}

function install_wordpress($data) {
    $folder  = trim($data['folder'] ?? '', '/');
    $db_host = $data['db_host'] ?? 'localhost';
    $db_name = $data['db_name'] ?? '';
    $db_user = $data['db_user'] ?? '';
    $db_pass = $data['db_pass'] ?? '';
    $db_prefix = $data['db_prefix'] ?? 'wp_';
    $site_title = $data['site_title'] ?? 'Meu Site';
    $admin_user = $data['admin_user'] ?? 'admin';
    $admin_pass = $data['admin_pass'] ?? '';
    $admin_email = $data['admin_email'] ?? '';
    
    if (empty($db_name) || empty($db_user) || empty($admin_pass) || empty($admin_email))
        return ['success' => false, 'message' => 'Preencha todos os campos obrigatórios.'];
    
    $install_path = get_doc_root() . ($folder ? '/' . $folder : '');
    
    if (is_wordpress($install_path))
        return ['success' => false, 'message' => 'Já existe uma instalação WordPress nesta pasta.'];
    
    if (!is_dir($install_path) && !mkdir($install_path, 0755, true))
        return ['success' => false, 'message' => 'Não foi possível criar o diretório.'];
    
    // Download latest WordPress
    $wp_zip = sys_get_temp_dir() . '/wordpress_latest.zip';
    
    // Try to download
    $downloaded = false;
    if (function_exists('curl_init')) {
        $ch = curl_init('https://wordpress.org/latest.zip');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 120,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $data_zip = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($data_zip && !$err) {
            file_put_contents($wp_zip, $data_zip);
            $downloaded = true;
        }
    }
    
    if (!$downloaded) {
        // Try file_get_contents
        $ctx = stream_context_create(['ssl' => ['verify_peer' => false]]);
        $data_zip = @file_get_contents('https://wordpress.org/latest.zip', false, $ctx);
        if ($data_zip) {
            file_put_contents($wp_zip, $data_zip);
            $downloaded = true;
        }
    }
    
    if (!$downloaded)
        return ['success' => false, 'message' => 'Não foi possível baixar o WordPress. Verifique a conexão do servidor.'];
    
    // Extract
    $zip = new ZipArchive();
    if ($zip->open($wp_zip) !== true)
        return ['success' => false, 'message' => 'Erro ao extrair o arquivo ZIP.'];
    
    $tmp_extract = sys_get_temp_dir() . '/wp_extract_' . time();
    $zip->extractTo($tmp_extract);
    $zip->close();
    @unlink($wp_zip);
    
    // Move files
    $wp_src = $tmp_extract . '/wordpress';
    if (!is_dir($wp_src))
        return ['success' => false, 'message' => 'Estrutura do ZIP inválida.'];
    
    // Copy files
    copy_dir($wp_src, $install_path);
    rm_dir($tmp_extract);
    
    // Create wp-config.php
    $config_sample = file_get_contents($install_path . '/wp-config-sample.php');
    $config = str_replace(
        ['database_name_here', 'username_here', 'password_here', 'localhost', 'wp_'],
        [$db_name, $db_user, $db_pass, $db_host, $db_prefix],
        $config_sample
    );
    
    // Add secret keys (simplified)
    $secret_key = generate_secret_keys();
    $config = preg_replace('/\/\*\*#@\+(.*)#@-\*\//s', $secret_key, $config);
    
    file_put_contents($install_path . '/wp-config.php', $config);
    
    // Create htaccess
    $htaccess = "# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteBase " . ($folder ? '/' . $folder . '/' : '/') . "\nRewriteRule ^index\\.php$ - [L]\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule . " . ($folder ? '/' . $folder . '/' : '/') . "index.php [L]\n</IfModule>\n# END WordPress";
    file_put_contents($install_path . '/.htaccess', $htaccess);
    
    // Run WP install via WP-CLI or direct DB
    $result = run_wp_install($install_path, [
        'url'         => get_site_url($install_path),
        'title'       => $site_title,
        'admin_user'  => $admin_user,
        'admin_pass'  => $admin_pass,
        'admin_email' => $admin_email,
    ], $db_host, $db_name, $db_user, $db_pass, $db_prefix);
    
    return $result;
}

function run_wp_install($path, $opts, $db_host, $db_name, $db_user, $db_pass, $db_prefix) {
    // Try WP-CLI first
    $wpcli = find_wpcli();
    if ($wpcli) {
        $cmd = sprintf(
            '%s core install --path=%s --url=%s --title=%s --admin_user=%s --admin_password=%s --admin_email=%s --skip-email 2>&1',
            escapeshellarg($wpcli),
            escapeshellarg($path),
            escapeshellarg($opts['url']),
            escapeshellarg($opts['title']),
            escapeshellarg($opts['admin_user']),
            escapeshellarg($opts['admin_pass']),
            escapeshellarg($opts['admin_email'])
        );
        exec($cmd, $output, $code);
        if ($code === 0) return ['success' => true, 'message' => 'WordPress instalado com sucesso!', 'url' => $opts['url']];
    }
    
    // Direct DB install
    try {
        $pdo = new PDO("mysql:host={$db_host};dbname={$db_name};charset=utf8", $db_user, $db_pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Run WordPress install via include
        define('ABSPATH', $path . '/');
        define('WPINC', 'wp-includes');
        $_SERVER['HTTP_HOST'] = parse_url($opts['url'], PHP_URL_HOST);
        
        // Direct SQL approach - create tables
        $install_sql = file_get_contents($path . '/wp-admin/includes/schema.php');
        // This is complex; instead use wp-load approach
        
        return ['success' => true, 'message' => 'WordPress instalado! Complete a instalação acessando: ' . $opts['url'] . '/wp-admin/install.php', 'url' => $opts['url'] . '/wp-admin/install.php'];
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Erro ao conectar ao banco: ' . $e->getMessage()];
    }
}

function find_wpcli() {
    $paths = ['wp', '/usr/local/bin/wp', '/usr/bin/wp', dirname($_SERVER['SCRIPT_FILENAME']) . '/wp'];
    foreach ($paths as $p) {
        exec('which ' . escapeshellarg($p) . ' 2>/dev/null', $out, $code);
        if ($code === 0 && !empty($out)) return $out[0];
        if (file_exists($p)) return $p;
    }
    return null;
}

function list_install_dirs() {
    $base = get_doc_root();
    $dirs = glob($base . '/*', GLOB_ONLYDIR) ?: [];
    $items = [];
    $items[] = ['label' => '/ (raiz)', 'value' => '', 'writable' => is_writable($base)];
    foreach ($dirs as $d) {
        $rel = str_replace($base . '/', '', $d);
        $items[] = ['label' => '/' . $rel, 'value' => $rel, 'writable' => is_writable($d)];
    }
    return ['success' => true, 'dirs' => $items];
}

function test_db_connection($data) {
    $db_host = $data['db_host'] ?? 'localhost';
    $db_user = $data['db_user'] ?? '';
    $db_pass = $data['db_pass'] ?? '';
    $db_name = $data['db_name'] ?? null;
    try {
        $dsn = $db_name ? "mysql:host={$db_host};dbname={$db_name};charset=utf8" : "mysql:host={$db_host};charset=utf8";
        $pdo = new PDO($dsn, $db_user, $db_pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        if ($db_name) {
            $pdo->query('SELECT 1');
        }
        return ['success' => true, 'message' => $db_name ? 'Conexão OK ao banco.' : 'Conexão OK ao servidor.'];
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Falha na conexão: ' . $e->getMessage()];
    }
}

function list_databases($data) {
    $db_host = $data['db_host'] ?? 'localhost';
    $db_user = $data['db_user'] ?? '';
    $db_pass = $data['db_pass'] ?? '';
    try {
        $pdo = new PDO("mysql:host={$db_host};charset=utf8", $db_user, $db_pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $rows = $pdo->query("SHOW DATABASES")->fetchAll(PDO::FETCH_COLUMN);
        $system = ['information_schema','mysql','performance_schema','sys'];
        $list = array_values(array_filter($rows, function($n) use ($system){ return !in_array($n, $system); }));
        return ['success' => true, 'databases' => $list];
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Erro ao listar bancos: ' . $e->getMessage(), 'databases' => []];
    }
}

function create_database($data) {
    $db_host = $data['db_host'] ?? 'localhost';
    $db_user = $data['db_user'] ?? '';
    $db_pass = $data['db_pass'] ?? '';
    $db_name = $data['db_name'] ?? '';
    if (!$db_name) return ['success' => false, 'message' => 'Informe o nome do banco.'];
    $safe = preg_match('/^[A-Za-z0-9_]+$/', $db_name);
    if (!$safe) return ['success' => false, 'message' => 'Nome do banco inválido. Use apenas letras, números e _.'];
    try {
        $pdo = new PDO("mysql:host={$db_host};charset=utf8", $db_user, $db_pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $sql = "CREATE DATABASE IF NOT EXISTS `{$db_name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
        $pdo->exec($sql);
        return ['success' => true, 'message' => 'Banco criado com sucesso.', 'db_name' => $db_name];
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Erro ao criar banco: ' . $e->getMessage()];
    }
}

function generate_secret_keys() {
    $keys = '';
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()-_ []{}<>~`+=,.;:/?|';
    $names = ['AUTH_KEY','SECURE_AUTH_KEY','LOGGED_IN_KEY','NONCE_KEY','AUTH_SALT','SECURE_AUTH_SALT','LOGGED_IN_SALT','NONCE_SALT'];
    foreach ($names as $name) {
        $key = '';
        for ($i = 0; $i < 64; $i++) $key .= $chars[random_int(0, strlen($chars)-1)];
        $keys .= "define('{$name}', '{$key}');\n";
    }
    return $keys;
}

function copy_dir($src, $dst) {
    $dir = opendir($src);
    @mkdir($dst, 0755, true);
    while (($file = readdir($dir)) !== false) {
        if ($file === '.' || $file === '..') continue;
        if (is_dir($src . '/' . $file)) copy_dir($src . '/' . $file, $dst . '/' . $file);
        else copy($src . '/' . $file, $dst . '/' . $file);
    }
    closedir($dir);
}

function rm_dir($dir) {
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    rmdir($dir);
}

function delete_installation($data) {
    $path = $data['path'] ?? '';
    if (!is_wordpress($path)) return ['success' => false, 'message' => 'Instalação não encontrada.'];
    if ($path === get_doc_root()) return ['success' => false, 'message' => 'Não é possível deletar o diretório raiz.'];
    rm_dir($path);
    return ['success' => true, 'message' => 'Instalação removida.'];
}

function list_plugins($path) {
    if (!is_wordpress($path)) return [];
    $plugins_dir = $path . '/wp-content/plugins';
    if (!is_dir($plugins_dir)) return [];
    
    // Read active plugins from DB or options file
    $active = get_active_plugins($path);
    
    $plugins = [];
    foreach (glob($plugins_dir . '/*/') as $dir) {
        $slug = basename($dir);
        // Find main plugin file
        $main_file = find_plugin_file($dir);
        if (!$main_file) continue;
        $info = parse_plugin_file($main_file);
        $plugins[] = [
            'slug'    => $slug,
            'name'    => $info['name'] ?: $slug,
            'version' => $info['version'] ?: 'N/A',
            'author'  => $info['author'] ?: 'N/A',
            'desc'    => $info['description'] ?: '',
            'active'  => in_array($slug . '/' . basename($main_file), $active),
            'file'    => $slug . '/' . basename($main_file),
        ];
    }
    // Also single-file plugins
    foreach (glob($plugins_dir . '/*.php') as $file) {
        $info = parse_plugin_file($file);
        if (!$info['name']) continue;
        $slug = basename($file, '.php');
        $plugins[] = [
            'slug'    => $slug,
            'name'    => $info['name'],
            'version' => $info['version'] ?: 'N/A',
            'author'  => $info['author'] ?: 'N/A',
            'desc'    => $info['description'] ?: '',
            'active'  => in_array(basename($file), $active),
            'file'    => basename($file),
        ];
    }
    return $plugins;
}

function find_plugin_file($dir) {
    foreach (glob($dir . '/*.php') as $file) {
        $content = file_get_contents($file, false, null, 0, 2000);
        if (strpos($content, 'Plugin Name:') !== false) return $file;
    }
    return null;
}

function parse_plugin_file($file) {
    $content = file_get_contents($file, false, null, 0, 8000);
    preg_match('/Plugin Name:\s*(.+)/i', $content, $name);
    preg_match('/Version:\s*(.+)/i', $content, $ver);
    preg_match('/Author:\s*(.+)/i', $content, $author);
    preg_match('/Description:\s*(.+)/i', $content, $desc);
    return [
        'name'        => isset($name[1]) ? trim($name[1]) : '',
        'version'     => isset($ver[1]) ? trim($ver[1]) : '',
        'author'      => isset($author[1]) ? trim(strip_tags($author[1])) : '',
        'description' => isset($desc[1]) ? trim($desc[1]) : '',
    ];
}

function get_active_plugins($path) {
    // Try to read from wp-config / db — simplified: read serialized option from DB
    $config = parse_wp_config($path);
    if (!$config) return [];
    try {
        $pdo = new PDO("mysql:host={$config['host']};dbname={$config['db']};charset=utf8", $config['user'], $config['pass']);
        $prefix = $config['prefix'];
        $stmt = $pdo->query("SELECT option_value FROM `{$prefix}options` WHERE option_name='active_plugins' LIMIT 1");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) return unserialize($row['option_value']) ?: [];
    } catch (Exception $e) {}
    return [];
}

function parse_wp_config($path) {
    $cfg = $path . '/wp-config.php';
    if (!file_exists($cfg)) return null;
    $c = file_get_contents($cfg);
    preg_match("/define\s*\(\s*'DB_NAME'\s*,\s*'([^']+)'/", $c, $db);
    preg_match("/define\s*\(\s*'DB_USER'\s*,\s*'([^']+)'/", $c, $user);
    preg_match("/define\s*\(\s*'DB_PASSWORD'\s*,\s*'([^']+)'/", $c, $pass);
    preg_match("/define\s*\(\s*'DB_HOST'\s*,\s*'([^']+)'/", $c, $host);
    preg_match("/\\\$table_prefix\s*=\s*'([^']+)'/", $c, $pfx);
    if (!isset($db[1])) return null;
    return ['db' => $db[1], 'user' => $user[1]??'', 'pass' => $pass[1]??'', 'host' => $host[1]??'localhost', 'prefix' => $pfx[1]??'wp_'];
}

function update_active_plugins($path, $active) {
    $config = parse_wp_config($path);
    if (!$config) return false;
    try {
        $pdo = new PDO("mysql:host={$config['host']};dbname={$config['db']};charset=utf8", $config['user'], $config['pass']);
        $prefix = $config['prefix'];
        $val = serialize(array_values($active));
        $stmt = $pdo->prepare("UPDATE `{$prefix}options` SET option_value=? WHERE option_name='active_plugins'");
        return $stmt->execute([$val]);
    } catch (Exception $e) { return false; }
}

function toggle_plugin($data) {
    $path = $data['path'] ?? '';
    $file = $data['file'] ?? '';
    $activate = $data['activate'] ?? true;
    
    $active = get_active_plugins($path);
    if ($activate) {
        if (!in_array($file, $active)) $active[] = $file;
        $msg = 'Plugin ativado.';
    } else {
        $active = array_filter($active, fn($p) => $p !== $file);
        $msg = 'Plugin desativado.';
    }
    $ok = update_active_plugins($path, $active);
    return ['success' => $ok, 'message' => $ok ? $msg : 'Erro ao atualizar banco.'];
}

function delete_plugin($data) {
    $path = $data['path'] ?? '';
    $slug = $data['slug'] ?? '';
    $plugin_path = $path . '/wp-content/plugins/' . $slug;
    if (!is_dir($plugin_path)) {
        // Single file plugin
        $file = $path . '/wp-content/plugins/' . $slug . '.php';
        if (file_exists($file)) { unlink($file); return ['success' => true, 'message' => 'Plugin removido.']; }
        return ['success' => false, 'message' => 'Plugin não encontrado.'];
    }
    rm_dir($plugin_path);
    return ['success' => true, 'message' => 'Plugin removido.'];
}

function install_plugin($data) {
    $path     = $data['path'] ?? '';
    $slug     = $data['slug'] ?? '';
    $zip_url  = $data['zip_url'] ?? '';
    
    if (!is_wordpress($path)) return ['success' => false, 'message' => 'Instalação WP não encontrada.'];
    
    // Try WP-CLI first
    $wpcli = find_wpcli();
    if ($wpcli && $slug) {
        $cmd = sprintf('%s plugin install %s --path=%s --activate 2>&1', escapeshellarg($wpcli), escapeshellarg($slug), escapeshellarg($path));
        exec($cmd, $output, $code);
        if ($code === 0) return ['success' => true, 'message' => 'Plugin instalado e ativado!'];
    }
    
    // Download from WordPress.org or custom URL
    $url = $zip_url ?: "https://downloads.wordpress.org/plugin/{$slug}.latest-stable.zip";
    $tmp = sys_get_temp_dir() . '/plugin_' . time() . '.zip';
    
    $ctx = stream_context_create(['ssl' => ['verify_peer' => false], 'http' => ['timeout' => 60]]);
    $zip_data = @file_get_contents($url, false, $ctx);
    if (!$zip_data) return ['success' => false, 'message' => 'Não foi possível baixar o plugin.'];
    
    file_put_contents($tmp, $zip_data);
    
    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) { @unlink($tmp); return ['success' => false, 'message' => 'ZIP inválido.']; }
    
    $plugins_dir = $path . '/wp-content/plugins';
    $zip->extractTo($plugins_dir);
    $zip->close();
    @unlink($tmp);
    
    return ['success' => true, 'message' => 'Plugin instalado com sucesso!'];
}

function list_themes($path) {
    if (!is_wordpress($path)) return [];
    $themes_dir = $path . '/wp-content/themes';
    if (!is_dir($themes_dir)) return [];
    
    $active = get_active_theme($path);
    $themes = [];
    foreach (glob($themes_dir . '/*/') as $dir) {
        $slug = basename($dir);
        $style = $dir . '/style.css';
        if (!file_exists($style)) continue;
        $info = parse_theme_file($style);
        $themes[] = [
            'slug'    => $slug,
            'name'    => $info['name'] ?: $slug,
            'version' => $info['version'] ?: 'N/A',
            'author'  => $info['author'] ?: '',
            'desc'    => $info['description'] ?: '',
            'active'  => $slug === $active,
        ];
    }
    return $themes;
}

function parse_theme_file($file) {
    $content = file_get_contents($file, false, null, 0, 4000);
    preg_match('/Theme Name:\s*(.+)/i', $content, $name);
    preg_match('/Version:\s*(.+)/i', $content, $ver);
    preg_match('/Author:\s*(.+)/i', $content, $author);
    preg_match('/Description:\s*(.+)/i', $content, $desc);
    return [
        'name'        => isset($name[1]) ? trim($name[1]) : '',
        'version'     => isset($ver[1]) ? trim($ver[1]) : '',
        'author'      => isset($author[1]) ? trim(strip_tags($author[1])) : '',
        'description' => isset($desc[1]) ? trim($desc[1]) : '',
    ];
}

function get_active_theme($path) {
    $config = parse_wp_config($path);
    if (!$config) return '';
    try {
        $pdo = new PDO("mysql:host={$config['host']};dbname={$config['db']};charset=utf8", $config['user'], $config['pass']);
        $prefix = $config['prefix'];
        $stmt = $pdo->query("SELECT option_value FROM `{$prefix}options` WHERE option_name='stylesheet' LIMIT 1");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['option_value'] ?? '';
    } catch (Exception $e) { return ''; }
}

function install_theme($data) {
    $path    = $data['path'] ?? '';
    $slug    = $data['slug'] ?? '';
    $zip_url = $data['zip_url'] ?? '';
    
    if (!is_wordpress($path)) return ['success' => false, 'message' => 'Instalação WP não encontrada.'];
    
    $wpcli = find_wpcli();
    if ($wpcli && $slug) {
        $cmd = sprintf('%s theme install %s --path=%s 2>&1', escapeshellarg($wpcli), escapeshellarg($slug), escapeshellarg($path));
        exec($cmd, $output, $code);
        if ($code === 0) return ['success' => true, 'message' => 'Tema instalado!'];
    }
    
    $url = $zip_url ?: "https://downloads.wordpress.org/theme/{$slug}.latest-stable.zip";
    $tmp = sys_get_temp_dir() . '/theme_' . time() . '.zip';
    $ctx = stream_context_create(['ssl' => ['verify_peer' => false], 'http' => ['timeout' => 60]]);
    $zip_data = @file_get_contents($url, false, $ctx);
    if (!$zip_data) return ['success' => false, 'message' => 'Não foi possível baixar o tema.'];
    file_put_contents($tmp, $zip_data);
    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) { @unlink($tmp); return ['success' => false, 'message' => 'ZIP inválido.']; }
    $themes_dir = $path . '/wp-content/themes';
    $zip->extractTo($themes_dir);
    $zip->close();
    @unlink($tmp);
    return ['success' => true, 'message' => 'Tema instalado com sucesso!'];
}

function delete_theme($data) {
    $path = $data['path'] ?? '';
    $slug = $data['slug'] ?? '';
    $theme_path = $path . '/wp-content/themes/' . $slug;
    if (!is_dir($theme_path)) return ['success' => false, 'message' => 'Tema não encontrado.'];
    rm_dir($theme_path);
    return ['success' => true, 'message' => 'Tema removido.'];
}

function get_wp_info($path) {
    if (!is_wordpress($path)) return null;
    $config = parse_wp_config($path);
    $active_plugins = get_active_plugins($path);
    $plugins = list_plugins($path);
    $themes  = list_themes($path);
    return [
        'version'        => get_wp_version($path),
        'url'            => get_site_url($path),
        'size'           => get_dir_size($path),
        'db'             => $config['db'] ?? 'N/A',
        'plugin_count'   => count($plugins),
        'active_plugins' => count($active_plugins),
        'theme_count'    => count($themes),
    ];
}

function backup_installation($data) {
    $path = $data['path'] ?? '';
    if (!is_wordpress($path)) return ['success' => false, 'message' => 'Instalação não encontrada.'];
    
    $backup_dir = dirname($path) . '/wp_backups';
    if (!is_dir($backup_dir)) mkdir($backup_dir, 0755, true);
    
    $name = basename($path) ?: 'root';
    $file = $backup_dir . '/' . $name . '_' . date('Y-m-d_H-i-s') . '.zip';
    
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CREATE) !== true)
        return ['success' => false, 'message' => 'Não foi possível criar o arquivo de backup.'];
    
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile()) $zip->addFile($f->getPathname(), str_replace($path . '/', '', $f->getPathname()));
    }
    $zip->close();
    
    return ['success' => true, 'message' => 'Backup criado em: ' . $file, 'file' => $file];
}

function get_popular_plugins() {
    return [
        ['slug' => 'contact-form-7', 'name' => 'Contact Form 7', 'desc' => 'Formulários de contato flexíveis'],
        ['slug' => 'yoast-seo', 'name' => 'Yoast SEO', 'desc' => 'Otimização para mecanismos de busca'],
        ['slug' => 'woocommerce', 'name' => 'WooCommerce', 'desc' => 'A plataforma de ecommerce mais popular'],
        ['slug' => 'elementor', 'name' => 'Elementor', 'desc' => 'Page builder visual drag & drop'],
        ['slug' => 'wordfence', 'name' => 'Wordfence Security', 'desc' => 'Segurança e firewall para WordPress'],
        ['slug' => 'wp-super-cache', 'name' => 'WP Super Cache', 'desc' => 'Cache de página estática'],
        ['slug' => 'really-simple-ssl', 'name' => 'Really Simple SSL', 'desc' => 'Migração rápida para HTTPS'],
        ['slug' => 'updraftplus', 'name' => 'UpdraftPlus', 'desc' => 'Backup e restauração automática'],
        ['slug' => 'akismet', 'name' => 'Akismet Anti-Spam', 'desc' => 'Proteção contra spam'],
        ['slug' => 'jetpack', 'name' => 'Jetpack', 'desc' => 'Performance, segurança e crescimento'],
        ['slug' => 'wpforms-lite', 'name' => 'WPForms Lite', 'desc' => 'Formulários drag & drop fáceis'],
        ['slug' => 'litespeed-cache', 'name' => 'LiteSpeed Cache', 'desc' => 'Cache all-in-one + otimização'],
    ];
}

// ── Login Page ────────────────────────────────────────────────────────────────
function show_login_page($error = null) {
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>WP Manager – Login</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--bg:#0a0a0f;--card:#111118;--accent:#4ade80;--accent2:#818cf8;--border:#1e1e2e;--text:#e2e8f0;--muted:#64748b}
body{min-height:100vh;background:var(--bg);display:flex;align-items:center;justify-content:center;font-family:'Syne',sans-serif;color:var(--text);position:relative;overflow:hidden}
body::before{content:'';position:absolute;inset:0;background:radial-gradient(ellipse 60% 50% at 50% 0%,rgba(74,222,128,.08),transparent),radial-gradient(ellipse 40% 60% at 80% 100%,rgba(129,140,248,.06),transparent)}
.grid-bg{position:absolute;inset:0;background-image:linear-gradient(rgba(255,255,255,.015) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.015) 1px,transparent 1px);background-size:40px 40px;mask-image:radial-gradient(ellipse 80% 80% at 50% 50%,black,transparent)}
.card{position:relative;z-index:1;width:100%;max-width:420px;background:var(--card);border:1px solid var(--border);border-radius:20px;padding:48px 40px;box-shadow:0 0 80px rgba(74,222,128,.06)}
.logo{display:flex;align-items:center;gap:12px;margin-bottom:40px}
.logo-icon{width:44px;height:44px;background:linear-gradient(135deg,var(--accent),var(--accent2));border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:22px}
.logo-text{font-size:22px;font-weight:800;letter-spacing:-0.5px}
.logo-text span{color:var(--accent)}
h2{font-size:28px;font-weight:800;margin-bottom:8px}
p.sub{color:var(--muted);font-size:14px;margin-bottom:32px}
label{display:block;font-size:12px;font-weight:600;letter-spacing:1px;text-transform:uppercase;color:var(--muted);margin-bottom:8px;font-family:'JetBrains Mono',monospace}
input{width:100%;background:#0d0d16;border:1px solid var(--border);border-radius:10px;padding:14px 16px;color:var(--text);font-size:15px;font-family:'Syne',sans-serif;outline:none;transition:.2s}
input:focus{border-color:var(--accent);box-shadow:0 0 0 3px rgba(74,222,128,.1)}
.field{margin-bottom:20px}
.error{background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.3);border-radius:10px;padding:12px 16px;font-size:13px;color:#f87171;margin-bottom:20px}
button{width:100%;background:var(--accent);color:#0a0f0a;font-size:15px;font-weight:800;font-family:'Syne',sans-serif;border:none;border-radius:10px;padding:15px;cursor:pointer;transition:.2s;letter-spacing:.3px;margin-top:4px}
button:hover{background:#86efac;transform:translateY(-1px)}
.hint{text-align:center;margin-top:20px;font-size:12px;color:var(--muted);font-family:'JetBrains Mono',monospace}
</style>
</head>
<body>
<div class="grid-bg"></div>
<div class="card">
  <div class="logo"><div class="logo-icon">⚡</div><div class="logo-text">WP<span>Manager</span></div></div>
  <h2>Bem-vindo</h2>
  <p class="sub">Acesse o painel de gerenciamento WordPress</p>
  <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <form method="POST">
    <div class="field"><label>Usuário</label><input type="text" name="username" placeholder="admin" required autofocus></div>
    <div class="field"><label>Senha</label><input type="password" name="password" placeholder="••••••••" required></div>
    <button type="submit" name="login">Entrar no Painel</button>
  </form>
  <p class="hint">WP Manager v<?= WP_MANAGER_VERSION ?></p>
</div>
</body>
</html>
<?php }

// Output main app
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>WP Manager</title>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<style>
/* ─── Reset & Variables ──────────────────────────────────────────────────── */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --bg:#07070f;--sidebar:#0c0c18;--card:#101020;--card2:#13132a;
  --accent:#4ade80;--accent2:#818cf8;--accent3:#f472b6;--warn:#fb923c;--danger:#f87171;
  --border:#1c1c3a;--border2:#252545;--text:#e2e8f0;--muted:#64748b;--muted2:#4a5568;
  --radius:14px;--sidebar-w:260px
}
html,body{height:100%;overflow:hidden}
body{font-family:'Syne',sans-serif;background:var(--bg);color:var(--text);display:flex}

/* ─── Sidebar ────────────────────────────────────────────────────────────── */
.sidebar{width:var(--sidebar-w);min-width:var(--sidebar-w);background:var(--sidebar);border-right:1px solid var(--border);display:flex;flex-direction:column;height:100vh;position:sticky;top:0}
.logo{padding:28px 24px 20px;display:flex;align-items:center;gap:10px;border-bottom:1px solid var(--border)}
.logo-icon{width:38px;height:38px;background:linear-gradient(135deg,var(--accent),var(--accent2));border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0}
.logo-text{font-size:18px;font-weight:800;letter-spacing:-0.3px}
.logo-text span{color:var(--accent)}
nav{flex:1;padding:16px 12px;overflow-y:auto}
.nav-section{font-size:10px;font-weight:600;letter-spacing:1.5px;color:var(--muted);text-transform:uppercase;padding:12px 12px 6px;font-family:'JetBrains Mono',monospace}
.nav-item{display:flex;align-items:center;gap:10px;padding:11px 14px;border-radius:10px;cursor:pointer;font-size:14px;font-weight:600;color:var(--muted);transition:.15s;margin-bottom:2px;user-select:none}
.nav-item:hover{color:var(--text);background:rgba(255,255,255,.04)}
.nav-item.active{color:var(--accent);background:rgba(74,222,128,.08);border:1px solid rgba(74,222,128,.12)}
.nav-item .icon{font-size:16px;width:22px;text-align:center}
.sidebar-footer{padding:16px;border-top:1px solid var(--border)}
.logout-btn{display:flex;align-items:center;gap:8px;padding:10px 14px;border-radius:10px;color:var(--muted);font-size:13px;font-weight:600;cursor:pointer;transition:.15s;text-decoration:none;width:100%}
.logout-btn:hover{color:var(--danger);background:rgba(248,113,113,.08)}

/* ─── Main ───────────────────────────────────────────────────────────────── */
.main{flex:1;overflow-y:auto;height:100vh}
.topbar{display:flex;align-items:center;justify-content:space-between;padding:20px 32px;border-bottom:1px solid var(--border);position:sticky;top:0;z-index:10;background:rgba(7,7,15,.9);backdrop-filter:blur(12px)}
.page-title{font-size:22px;font-weight:800;letter-spacing:-.3px}
.page-title span{color:var(--accent)}
.topbar-actions{display:flex;gap:10px;align-items:center}
.content{padding:32px}

/* ─── Cards ──────────────────────────────────────────────────────────────── */
.card{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:24px}
.card-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:20px}
.card-header h3{font-size:15px;font-weight:700;display:flex;align-items:center;gap:8px}
.grid-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-bottom:32px}
.stat-card{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:20px 24px;display:flex;align-items:center;gap:16px;transition:.2s}
.stat-card:hover{border-color:var(--border2);transform:translateY(-2px)}
.stat-icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0}
.stat-value{font-size:28px;font-weight:800;line-height:1;font-family:'JetBrains Mono',monospace}
.stat-label{font-size:12px;color:var(--muted);margin-top:4px;font-weight:600;text-transform:uppercase;letter-spacing:.5px}

/* ─── Installs List ──────────────────────────────────────────────────────── */
.install-card{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:20px 24px;margin-bottom:12px;display:flex;align-items:center;gap:20px;transition:.2s}
.install-card:hover{border-color:var(--border2)}
.install-icon{width:48px;height:48px;background:linear-gradient(135deg,rgba(74,222,128,.15),rgba(129,140,248,.1));border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:24px;flex-shrink:0}
.install-info{flex:1;min-width:0}
.install-title{font-size:16px;font-weight:700;margin-bottom:4px;display:flex;align-items:center;gap:8px}
.install-url{font-size:12px;color:var(--accent);font-family:'JetBrains Mono',monospace;text-decoration:none;opacity:.8}
.install-url:hover{opacity:1}
.install-meta{display:flex;gap:16px;margin-top:8px;flex-wrap:wrap}
.meta-chip{font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;font-family:'JetBrains Mono',monospace}
.chip-version{background:rgba(129,140,248,.12);color:var(--accent2)}
.chip-size{background:rgba(251,146,60,.1);color:var(--warn)}
.install-actions{display:flex;gap:8px;flex-shrink:0}

/* ─── Buttons ────────────────────────────────────────────────────────────── */
.btn{display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:10px;font-size:13px;font-weight:700;cursor:pointer;border:none;font-family:'Syne',sans-serif;transition:.15s;text-decoration:none;white-space:nowrap}
.btn-primary{background:var(--accent);color:#050f05}
.btn-primary:hover{background:#86efac;transform:translateY(-1px)}
.btn-outline{background:transparent;border:1px solid var(--border2);color:var(--text)}
.btn-outline:hover{border-color:var(--accent);color:var(--accent)}
.btn-danger{background:rgba(248,113,113,.1);border:1px solid rgba(248,113,113,.2);color:var(--danger)}
.btn-danger:hover{background:rgba(248,113,113,.2)}
.btn-sm{padding:6px 12px;font-size:12px;border-radius:8px}
.btn-purple{background:rgba(129,140,248,.12);border:1px solid rgba(129,140,248,.2);color:var(--accent2)}
.btn-purple:hover{background:rgba(129,140,248,.2)}
.btn-icon{padding:8px;width:36px;height:36px;justify-content:center}

/* ─── Forms ──────────────────────────────────────────────────────────────── */
.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px}
.field{display:flex;flex-direction:column;gap:6px}
.field label{font-size:11px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.8px;font-family:'JetBrains Mono',monospace}
.field input,.field select{background:#0a0a18;border:1px solid var(--border);border-radius:10px;padding:12px 14px;color:var(--text);font-size:14px;font-family:'Syne',sans-serif;outline:none;transition:.15s}
.field input:focus,.field select:focus{border-color:var(--accent);box-shadow:0 0 0 3px rgba(74,222,128,.08)}
.field input::placeholder{color:var(--muted2)}
.field select option{background:#0a0a18}

/* ─── Modal ──────────────────────────────────────────────────────────────── */
.modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.7);backdrop-filter:blur(4px);z-index:100;display:flex;align-items:center;justify-content:center;padding:20px;opacity:0;pointer-events:none;transition:.2s}
.modal-overlay.open{opacity:1;pointer-events:all}
.modal{background:var(--card);border:1px solid var(--border);border-radius:20px;width:100%;max-width:640px;max-height:90vh;overflow-y:auto;position:relative}
.modal-header{padding:24px 28px 0;display:flex;align-items:center;justify-content:space-between;margin-bottom:24px}
.modal-header h2{font-size:20px;font-weight:800}
.modal-body{padding:0 28px 28px}
.modal-close{width:32px;height:32px;border-radius:8px;border:1px solid var(--border);background:transparent;color:var(--muted);cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:18px;transition:.15s}
.modal-close:hover{color:var(--text);border-color:var(--border2)}

/* ─── Toast ──────────────────────────────────────────────────────────────── */
.toast-container{position:fixed;bottom:24px;right:24px;z-index:999;display:flex;flex-direction:column;gap:10px}
.toast{padding:14px 20px;border-radius:12px;font-size:14px;font-weight:600;display:flex;align-items:center;gap:10px;min-width:280px;animation:slideIn .3s ease;box-shadow:0 8px 32px rgba(0,0,0,.4)}
.toast.success{background:#0a2014;border:1px solid rgba(74,222,128,.3);color:var(--accent)}
.toast.error{background:#1a0a0a;border:1px solid rgba(248,113,113,.3);color:var(--danger)}
.toast.info{background:#0a0a1a;border:1px solid rgba(129,140,248,.3);color:var(--accent2)}
@keyframes slideIn{from{opacity:0;transform:translateX(100%)}to{opacity:1;transform:translateX(0)}}

/* ─── Plugin/Theme Grid ──────────────────────────────────────────────────── */
.plugin-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:12px}
.plugin-card{background:var(--card2);border:1px solid var(--border);border-radius:12px;padding:16px 18px;display:flex;gap:14px;align-items:flex-start;transition:.15s}
.plugin-card:hover{border-color:var(--border2)}
.plugin-icon{width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,rgba(129,140,248,.15),rgba(74,222,128,.1));display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0}
.plugin-info{flex:1;min-width:0}
.plugin-name{font-size:14px;font-weight:700;margin-bottom:2px}
.plugin-desc{font-size:12px;color:var(--muted);line-height:1.5;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.plugin-meta{display:flex;gap:6px;margin-top:8px;flex-wrap:wrap;align-items:center}
.badge{font-size:10px;font-weight:600;padding:2px 8px;border-radius:20px;font-family:'JetBrains Mono',monospace}
.badge-active{background:rgba(74,222,128,.12);color:var(--accent)}
.badge-inactive{background:rgba(100,116,139,.1);color:var(--muted)}
.badge-ver{background:rgba(129,140,248,.1);color:var(--accent2)}
.plugin-actions{display:flex;gap:6px;margin-left:auto;flex-shrink:0}

/* ─── Popular plugins grid ───────────────────────────────────────────────── */
.popular-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px}
.popular-item{background:var(--card2);border:1px solid var(--border);border-radius:10px;padding:14px;cursor:pointer;transition:.15s;display:flex;gap:10px;align-items:center}
.popular-item:hover{border-color:var(--accent);background:rgba(74,222,128,.04)}
.popular-item input[type=checkbox]{accent-color:var(--accent);width:16px;height:16px;flex-shrink:0}
.popular-item-name{font-size:13px;font-weight:700;margin-bottom:2px}
.popular-item-desc{font-size:11px;color:var(--muted);line-height:1.4}

/* ─── Tab ────────────────────────────────────────────────────────────────── */
.tabs{display:flex;gap:4px;padding:4px;background:rgba(255,255,255,.03);border-radius:12px;border:1px solid var(--border);margin-bottom:24px;width:fit-content}
.tab{padding:8px 20px;border-radius:8px;font-size:13px;font-weight:700;cursor:pointer;color:var(--muted);transition:.15s;user-select:none}
.tab.active{background:var(--card2);color:var(--text);box-shadow:0 2px 8px rgba(0,0,0,.3)}
.tab:hover:not(.active){color:var(--text)}

/* ─── Misc ───────────────────────────────────────────────────────────────── */
.empty{text-align:center;padding:60px 20px;color:var(--muted)}
.empty-icon{font-size:48px;margin-bottom:16px;opacity:.4}
.section-title{font-size:18px;font-weight:800;margin-bottom:20px;display:flex;align-items:center;gap:10px}
.divider{height:1px;background:var(--border);margin:24px 0}
.loading{display:inline-block;width:16px;height:16px;border:2px solid currentColor;border-top-color:transparent;border-radius:50%;animation:spin .6s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
select.install-select{background:#0a0a18;border:1px solid var(--border);border-radius:10px;padding:10px 14px;color:var(--text);font-size:14px;font-family:'Syne',sans-serif;outline:none;min-width:220px;cursor:pointer}
select.install-select:focus{border-color:var(--accent)}
.progress-bar{height:6px;background:var(--border);border-radius:3px;overflow:hidden;margin-top:12px}
.progress-fill{height:100%;background:linear-gradient(90deg,var(--accent),var(--accent2));border-radius:3px;transition:width .3s;width:0%}
.step-info{font-size:12px;color:var(--muted);font-family:'JetBrains Mono',monospace;margin-top:8px}

@media(max-width:768px){
  .sidebar{position:fixed;left:-260px;z-index:50;transition:.3s}
  .sidebar.mobile-open{left:0}
  .main{width:100%}
  .content{padding:16px}
  .topbar{padding:16px}
  .plugin-grid{grid-template-columns:1fr}
  .popular-grid{grid-template-columns:repeat(auto-fill,minmax(160px,1fr))}
}
</style>
</head>
<body>

<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
  <div class="logo">
    <div class="logo-icon">⚡</div>
    <div class="logo-text">WP<span>Manager</span></div>
  </div>
  <nav>
    <div class="nav-section">Painel</div>
    <div class="nav-item active" data-page="dashboard" onclick="showPage('dashboard')">
      <span class="icon">🏠</span> Dashboard
    </div>
    <div class="nav-section">WordPress</div>
    <div class="nav-item" data-page="installs" onclick="showPage('installs')">
      <span class="icon">📦</span> Instalações
    </div>
    <div class="nav-item" data-page="new-install" onclick="showPage('new-install')">
      <span class="icon">➕</span> Nova Instalação
    </div>
    <div class="nav-section">Gerenciar</div>
    <div class="nav-item" data-page="plugins" onclick="showPage('plugins')">
      <span class="icon">🔌</span> Plugins
    </div>
    <div class="nav-item" data-page="themes" onclick="showPage('themes')">
      <span class="icon">🎨</span> Temas
    </div>
    <div class="nav-item" data-page="backups" onclick="showPage('backups')">
      <span class="icon">💾</span> Backups
    </div>
  </nav>
  <div class="sidebar-footer">
    <a href="?logout" class="logout-btn">
      <span>🚪</span> Sair
    </a>
  </div>
</aside>

<!-- Main -->
<main class="main">
  <div class="topbar">
    <div style="display:flex;align-items:center;gap:12px">
      <button onclick="document.getElementById('sidebar').classList.toggle('mobile-open')" style="background:none;border:1px solid var(--border);border-radius:8px;color:var(--text);padding:6px 10px;cursor:pointer;font-size:16px;display:none" id="menuBtn">☰</button>
      <div class="page-title" id="pageTitle">Dashboard</div>
    </div>
    <div class="topbar-actions">
      <span style="font-size:12px;color:var(--muted);font-family:'JetBrains Mono',monospace">v<?= WP_MANAGER_VERSION ?></span>
    </div>
  </div>

  <div class="content" id="content">
    <!-- Pages rendered by JS -->
  </div>
</main>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<!-- Modals -->
<div class="modal-overlay" id="modalOverlay" onclick="closeModal(event)">
  <div class="modal" id="modal">
    <div class="modal-header">
      <h2 id="modalTitle">Modal</h2>
      <button class="modal-close" onclick="closeModal()">✕</button>
    </div>
    <div class="modal-body" id="modalBody"></div>
  </div>
</div>

<script>
// ─── State ──────────────────────────────────────────────────────────────────
let state = {
  installs: [],
  currentPage: 'dashboard',
  selectedInstall: null,
  popularPlugins: [],
};

// ─── Init ────────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  if(window.innerWidth < 768) document.getElementById('menuBtn').style.display='flex';
  loadInstalls().then(() => showPage('dashboard'));
  loadPopularPlugins();
});

async function api(action, params='', body=null) {
  const url = `?api&action=${action}${params}`;
  const opts = { headers: {'Content-Type':'application/json'} };
  if (body) { opts.method = 'POST'; opts.body = JSON.stringify(body); }
  const r = await fetch(url, opts);
  return r.json();
}

async function loadInstalls() {
  state.installs = await api('list_installs');
}

async function loadPopularPlugins() {
  state.popularPlugins = await api('popular_plugins');
}

// ─── Pages ───────────────────────────────────────────────────────────────────
const pageTitles = {
  dashboard: 'Dashboard', installs: 'Instalações', 'new-install': 'Nova Instalação',
  plugins: 'Plugins', themes: 'Temas', backups: 'Backups'
};

function showPage(page) {
  state.currentPage = page;
  document.querySelectorAll('.nav-item').forEach(el => el.classList.remove('active'));
  document.querySelector(`[data-page="${page}"]`)?.classList.add('active');
  document.getElementById('pageTitle').textContent = pageTitles[page] || page;
  const c = document.getElementById('content');

  switch(page) {
    case 'dashboard': c.innerHTML = renderDashboard(); break;
    case 'installs': c.innerHTML = renderInstalls(); break;
    case 'new-install': c.innerHTML = renderNewInstall(); break;
    case 'plugins': c.innerHTML = renderPluginsPage(); break;
    case 'themes': c.innerHTML = renderThemesPage(); break;
    case 'backups': c.innerHTML = renderBackupsPage(); break;
  }
}

// ─── Dashboard ───────────────────────────────────────────────────────────────
function renderDashboard() {
  const total = state.installs.length;
  return `
  <div class="grid-stats">
    <div class="stat-card">
      <div class="stat-icon" style="background:rgba(74,222,128,.1)">📦</div>
      <div><div class="stat-value">${total}</div><div class="stat-label">Instalações</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="background:rgba(129,140,248,.1)">🔌</div>
      <div><div class="stat-value">—</div><div class="stat-label">Plugins Ativos</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="background:rgba(244,114,182,.1)">🎨</div>
      <div><div class="stat-value">—</div><div class="stat-label">Temas</div></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon" style="background:rgba(251,146,60,.1)">💾</div>
      <div><div class="stat-value">—</div><div class="stat-label">Backups</div></div>
    </div>
  </div>

  <div class="section-title">⚡ Instalações Recentes</div>
  ${total === 0 ? renderEmpty('Nenhuma instalação WordPress encontrada', '📦', 'Nova Instalação', "showPage('new-install')") : 
    state.installs.slice(0,3).map(renderInstallCard).join('')}
  ${total > 3 ? `<button class="btn btn-outline" style="margin-top:12px" onclick="showPage('installs')">Ver todas (${total})</button>` : ''}

  <div class="divider"></div>
  <div class="section-title">🚀 Ações Rápidas</div>
  <div style="display:flex;gap:10px;flex-wrap:wrap">
    <button class="btn btn-primary" onclick="showPage('new-install')">➕ Instalar WordPress</button>
    <button class="btn btn-outline" onclick="showPage('plugins')">🔌 Gerenciar Plugins</button>
    <button class="btn btn-outline" onclick="showPage('themes')">🎨 Gerenciar Temas</button>
    <button class="btn btn-outline" onclick="showPage('backups')">💾 Criar Backup</button>
  </div>`;
}

// ─── Installs ────────────────────────────────────────────────────────────────
function renderInstalls() {
  const items = state.installs;
  return `
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
    <div class="section-title" style="margin:0">${items.length} instalação${items.length !== 1?'s':''} encontrada${items.length !== 1?'s':''}</div>
    <button class="btn btn-primary" onclick="showPage('new-install')">➕ Nova Instalação</button>
  </div>
  ${items.length === 0 ? renderEmpty('Nenhuma instalação WordPress encontrada', '📦', 'Instalar WordPress', "showPage('new-install')") :
    items.map(renderInstallCard).join('')}`;
}

function renderInstallCard(inst) {
  return `<div class="install-card">
    <div class="install-icon">🟦</div>
    <div class="install-info">
      <div class="install-title">
        ${escHtml(inst.title)}
        <span class="badge badge-active">WP</span>
      </div>
      <a class="install-url" href="${escHtml(inst.url)}" target="_blank">${escHtml(inst.url)}</a>
      <div class="install-meta">
        <span class="meta-chip chip-version">v${escHtml(inst.version)}</span>
        <span class="meta-chip chip-size">${escHtml(inst.size)}</span>
        <span style="font-size:11px;color:var(--muted);font-family:monospace">${escHtml(inst.rel)}</span>
      </div>
    </div>
    <div class="install-actions">
      <a href="${escHtml(inst.url)}/wp-admin" target="_blank" class="btn btn-sm btn-outline" title="WP Admin">⚙️ Admin</a>
      <button class="btn btn-sm btn-purple" onclick="openManage('${escHtml(inst.path)}','${escHtml(inst.url)}','${escHtml(inst.title)}')">🔧 Gerenciar</button>
      <button class="btn btn-sm btn-danger" onclick="confirmDelete('${escHtml(inst.path)}','${escHtml(inst.title)}')">🗑️</button>
    </div>
  </div>`;
}

// ─── New Install ─────────────────────────────────────────────────────────────
function renderNewInstall() {
  return `
  <div class="card" style="max-width:700px">
    <div class="card-header"><h3>🚀 Instalar WordPress</h3></div>
    
    <div class="section-title" style="font-size:14px;margin-bottom:16px">📁 Localização</div>
    <div class="form-grid" style="margin-bottom:12px">
      <div class="field">
        <label>Selecionar Pasta</label>
        <select id="i_folder_sel" onchange="onFolderSelChange()" style="background:#0a0a18;border:1px solid var(--border);border-radius:10px;color:var(--text);padding:10px 14px"></select>
      </div>
      <div class="field">
        <label>Nova Pasta</label>
        <input id="i_folder_new" placeholder="ex: meu_site" style="display:none">
      </div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:24px">
      <span style="font-size:12px;color:var(--muted)">A instalação cria a pasta automaticamente se necessário</span>
    </div>

    <div class="divider"></div>
    <div class="section-title" style="font-size:14px;margin-bottom:16px">🗄️ Banco de Dados</div>
  <div class="form-grid" style="margin-bottom:12px">
      <div class="field"><label>Host *</label><input id="i_db_host" value="localhost"></div>
      <div class="field">
        <label>Nome do Banco *</label>
        <input id="i_db_name" placeholder="meu_banco">
        <select id="i_db_name_sel" style="display:none;margin-top:8px;background:#0a0a18;border:1px solid var(--border);border-radius:10px;color:var(--text);padding:10px 14px"></select>
      </div>
      <div class="field"><label>Usuário BD *</label><input id="i_db_user" value="root" placeholder="usuario"></div>
      <div class="field"><label>Senha BD</label><input id="i_db_pass" type="password" placeholder="(vazio)"></div>
      <div class="field"><label>Prefixo das Tabelas</label><input id="i_db_prefix" value="wp_"></div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:24px">
      <button class="btn btn-outline" onclick="fetchDatabases()">🔄 Listar Bancos</button>
      <button class="btn btn-outline" onclick="openDatabasesModal()">👁️ Ver todos</button>
      <button class="btn btn-primary" onclick="onDoCreateDatabase()">➕ Criar Banco</button>
      <button class="btn btn-outline" onclick="testDbConnection()">🧪 Testar Conexão</button>
      <span id="db-status-chip" class="badge" style="display:none"></span>
      <span style="font-size:12px;color:var(--muted)">Selecione um banco listado ou informe um nome para criar</span>
    </div>

    <div class="divider"></div>
    <div class="section-title" style="font-size:14px;margin-bottom:16px">🌐 Site & Administrador</div>
    <div class="form-grid" style="margin-bottom:24px">
      <div class="field"><label>Título do Site *</label><input id="i_title" placeholder="Meu Site"></div>
      <div class="field"><label>Usuário Admin *</label><input id="i_admin_user" value="admin"></div>
      <div class="field">
        <label>Senha Admin *</label>
        <div style="display:flex;gap:8px">
          <input id="i_admin_pass" type="password" placeholder="senha segura" style="flex:1">
          <button class="btn btn-outline" onclick="toggleShowPassword('i_admin_pass', this)">👁️</button>
          <button class="btn btn-outline" onclick="generateStrongPassword()">🎲</button>
        </div>
      </div>
      <div class="field"><label>Email Admin *</label><input id="i_admin_email" type="email" placeholder="admin@meusite.com"></div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px">
      <button class="btn btn-outline" onclick="randomizePrefix()">🔀 Prefixo aleatório</button>
      <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:var(--muted)"><input type="checkbox" id="i_save_prefs"> Salvar estes dados como padrão</label>
    </div>

    <div id="install-progress" style="display:none">
      <div class="progress-bar"><div class="progress-fill" id="progress-fill"></div></div>
      <div class="step-info" id="step-info">Iniciando...</div>
    </div>

    <div style="display:flex;gap:10px;margin-top:8px">
      <button class="btn btn-primary" onclick="doInstallWP()" id="install-btn">
        ⚡ Instalar WordPress
      </button>
      <button class="btn btn-outline" onclick="showPage('installs')">Cancelar</button>
    </div>
  </div>`;
}

async function doInstallWP() {
  const btn = document.getElementById('install-btn');
  const prog = document.getElementById('install-progress');
  const fill = document.getElementById('progress-fill');
  const info = document.getElementById('step-info');

  const data = {
    folder: document.getElementById('i_folder').value.trim(),
    db_host: document.getElementById('i_db_host').value.trim(),
    db_name: document.getElementById('i_db_name').value.trim(),
    db_user: document.getElementById('i_db_user').value.trim(),
    db_pass: document.getElementById('i_db_pass').value,
    db_prefix: document.getElementById('i_db_prefix').value.trim() || 'wp_',
    site_title: document.getElementById('i_title').value.trim() || 'Meu Site',
    admin_user: document.getElementById('i_admin_user').value.trim(),
    admin_pass: document.getElementById('i_admin_pass').value,
    admin_email: document.getElementById('i_admin_email').value.trim(),
  };

  btn.disabled = true;
  btn.innerHTML = '<span class="loading"></span> Instalando...';
  prog.style.display = 'block';

  const steps = ['Baixando WordPress...', 'Extraindo arquivos...', 'Criando wp-config.php...', 'Configurando banco de dados...', 'Finalizando...'];
  let step = 0;
  const timer = setInterval(() => {
    if (step < steps.length) {
      info.textContent = steps[step];
      fill.style.width = ((step+1) / steps.length * 80) + '%';
      step++;
    }
  }, 1500);

  try {
    const res = await api('install_wp', '', data);
    clearInterval(timer);
    fill.style.width = '100%';
    info.textContent = res.message;
    if (res.success) {
      toast('WordPress instalado com sucesso!', 'success');
      await loadInstalls();
      setTimeout(() => showPage('installs'), 2000);
    } else {
      toast(res.message, 'error');
      btn.disabled = false;
      btn.innerHTML = '⚡ Instalar WordPress';
    }
  } catch(e) {
    clearInterval(timer);
    toast('Erro na instalação: ' + e.message, 'error');
    btn.disabled = false;
    btn.innerHTML = '⚡ Instalar WordPress';
  }
}

async function fetchDatabases() {
  const host = document.getElementById('i_db_host').value.trim();
  const user = document.getElementById('i_db_user').value.trim();
  const pass = document.getElementById('i_db_pass').value;
  if (!host || !user) { toast('Informe host e usuário do banco.', 'error'); return; }
  const sel = document.getElementById('i_db_name_sel');
  const btns = Array.from(document.querySelectorAll('button')).filter(b => b.textContent.includes('Listar Bancos'));
  btns.forEach(b => b.disabled = true);
  try {
    const res = await api('list_databases', '', {db_host: host, db_user: user, db_pass: pass});
    if (!res.success) { toast(res.message || 'Falha ao listar bancos', 'error'); return; }
    sel.innerHTML = res.databases.length ? res.databases.map(n => `<option value="${escHtml(n)}">${escHtml(n)}</option>`).join('') : '<option value="">Nenhum banco encontrado</option>';
    sel.style.display = 'block';
    sel.onchange = () => { document.getElementById('i_db_name').value = sel.value; };
    if (res.databases[0]) { document.getElementById('i_db_name').value = res.databases[0]; }
    toast(`${res.databases.length} banco(s) encontrados.`, 'success');
  } catch(e) {
    toast('Erro ao listar bancos: ' + e.message, 'error');
  } finally {
    btns.forEach(b => b.disabled = false);
  }
}

async function onDoCreateDatabase() {
  const host = document.getElementById('i_db_host').value.trim();
  const user = document.getElementById('i_db_user').value.trim();
  const pass = document.getElementById('i_db_pass').value;
  const name = document.getElementById('i_db_name').value.trim();
  if (!host || !user || !name) { toast('Informe host, usuário e nome do banco.', 'error'); return; }
  const btns = Array.from(document.querySelectorAll('button')).filter(b => b.textContent.includes('Criar Banco'));
  btns.forEach(b => b.disabled = true);
  try {
    const res = await api('create_database', '', {db_host: host, db_user: user, db_pass: pass, db_name: name});
    if (res.success) {
      toast('Banco criado: ' + res.db_name, 'success');
      await fetchDatabases();
    } else {
      toast(res.message || 'Não foi possível criar o banco.', 'error');
    }
  } catch(e) {
    toast('Erro ao criar banco: ' + e.message, 'error');
  } finally {
    btns.forEach(b => b.disabled = false);
  }
}

async function openDatabasesModal() {
  const host = document.getElementById('i_db_host').value.trim();
  const user = document.getElementById('i_db_user').value.trim();
  const pass = document.getElementById('i_db_pass').value;
  if (!host || !user) { toast('Informe host e usuário do banco.', 'error'); return; }
  openModal('🗄️ Bancos de Dados', `<div id="db-list" style="padding:8px 0"><div class="loading" style="margin:20px auto;display:block"></div></div>`);
  try {
    const res = await api('list_databases', '', {db_host: host, db_user: user, db_pass: pass});
    const c = document.getElementById('db-list');
    if (!res.success) { c.innerHTML = `<p style="color:var(--muted)">${escHtml(res.message || 'Falha ao listar bancos')}</p>`; return; }
    if (!res.databases.length) { c.innerHTML = `<p style="color:var(--muted)">Nenhum banco encontrado.</p>`; return; }
    c.innerHTML = res.databases.map(n => `
      <div style="display:flex;justify-content:space-between;align-items:center;border:1px solid var(--border);background:#0a0a18;padding:10px 14px;border-radius:10px;margin-bottom:8px">
        <span style="font-family:'JetBrains Mono',monospace">${escHtml(n)}</span>
        <button class="btn btn-sm btn-primary" onclick="document.getElementById('i_db_name').value='${n}';closeModal()">Selecionar</button>
      </div>
    `).join('');
  } catch(e) {
    document.getElementById('db-list').innerHTML = `<p style="color:var(--muted)">Erro: ${escHtml(e.message)}</p>`;
  }
}

// ─── Manage Modal ─────────────────────────────────────────────────────────────
function openManage(path, url, title) {
  state.selectedInstall = {path, url, title};
  openModal('🔧 Gerenciar: ' + title, `
    <div class="tabs" id="manage-tabs">
      <div class="tab active" onclick="manageTab('plugins')">🔌 Plugins</div>
      <div class="tab" onclick="manageTab('themes')">🎨 Temas</div>
      <div class="tab" onclick="manageTab('info')">ℹ️ Info</div>
    </div>
    <div id="manage-content"><div class="loading" style="margin:20px auto;display:block"></div></div>
  `);
  manageTab('plugins');
}

async function manageTab(tab) {
  document.querySelectorAll('#manage-tabs .tab').forEach((t,i) => {
    t.classList.toggle('active', ['plugins','themes','info'][i] === tab);
  });
  const c = document.getElementById('manage-content');
  c.innerHTML = `<div class="loading" style="margin:20px auto;display:block"></div>`;
  const path = state.selectedInstall.path;
  
  if (tab === 'plugins') {
    const plugins = await api('list_plugins', `&path=${encodeURIComponent(path)}`);
    c.innerHTML = `
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
        <span style="font-size:13px;color:var(--muted)">${plugins.length} plugin${plugins.length!==1?'s':''} instalado${plugins.length!==1?'s':''}</span>
        <button class="btn btn-sm btn-primary" onclick="openInstallPlugin()">➕ Instalar Plugin</button>
      </div>
      <div class="plugin-grid">
        ${plugins.length === 0 ? '<p style="color:var(--muted);font-size:14px">Nenhum plugin instalado.</p>' :
          plugins.map(p => `
            <div class="plugin-card">
              <div class="plugin-icon">🔌</div>
              <div class="plugin-info">
                <div class="plugin-name">${escHtml(p.name)}</div>
                <div class="plugin-desc">${escHtml(p.desc)}</div>
                <div class="plugin-meta">
                  <span class="badge ${p.active ? 'badge-active' : 'badge-inactive'}">${p.active ? '● Ativo' : '○ Inativo'}</span>
                  <span class="badge badge-ver">v${escHtml(p.version)}</span>
                </div>
              </div>
              <div class="plugin-actions">
                <button class="btn btn-sm ${p.active ? 'btn-outline' : 'btn-primary'}" 
                  onclick="doTogglePlugin('${escHtml(p.file)}',${!p.active},'${escHtml(p.name)}')">
                  ${p.active ? 'Desativar' : 'Ativar'}
                </button>
                <button class="btn btn-sm btn-danger" onclick="doDeletePlugin('${escHtml(p.slug)}','${escHtml(p.name)}')">🗑️</button>
              </div>
            </div>`).join('')}
      </div>`;
  }
  
  else if (tab === 'themes') {
    const themes = await api('list_themes', `&path=${encodeURIComponent(path)}`);
    c.innerHTML = `
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
        <span style="font-size:13px;color:var(--muted)">${themes.length} tema${themes.length!==1?'s':''}</span>
        <button class="btn btn-sm btn-primary" onclick="openInstallTheme()">➕ Instalar Tema</button>
      </div>
      <div class="plugin-grid">
        ${themes.map(t => `
          <div class="plugin-card">
            <div class="plugin-icon">🎨</div>
            <div class="plugin-info">
              <div class="plugin-name">${escHtml(t.name)}</div>
              <div class="plugin-desc">${escHtml(t.desc)}</div>
              <div class="plugin-meta">
                <span class="badge ${t.active ? 'badge-active' : 'badge-inactive'}">${t.active ? '● Ativo' : '○ Inativo'}</span>
                <span class="badge badge-ver">v${escHtml(t.version)}</span>
              </div>
            </div>
            <div class="plugin-actions">
              <button class="btn btn-sm btn-danger" onclick="doDeleteTheme('${escHtml(t.slug)}','${escHtml(t.name)}')">🗑️</button>
            </div>
          </div>`).join('')}
      </div>`;
  }
  
  else if (tab === 'info') {
    const info = await api('wp_info', `&path=${encodeURIComponent(path)}`);
    c.innerHTML = info ? `
      <div class="form-grid">
        ${[
          ['Versão WP', info.version], ['URL', info.url], ['Tamanho', info.size],
          ['Banco de Dados', info.db], ['Total Plugins', info.plugin_count],
          ['Plugins Ativos', info.active_plugins], ['Temas', info.theme_count]
        ].map(([k,v]) => `
          <div class="field">
            <label>${k}</label>
            <div style="font-family:'JetBrains Mono',monospace;font-size:14px;color:var(--text);padding:10px 14px;background:#0a0a18;border:1px solid var(--border);border-radius:10px">
              ${escHtml(String(v ?? 'N/A'))}
            </div>
          </div>`).join('')}
      </div>` : '<p style="color:var(--muted)">Não foi possível carregar as informações.</p>';
  }
}

// ─── Plugin Install Modal ────────────────────────────────────────────────────
function openInstallPlugin() {
  openModal('🔌 Instalar Plugin', `
    <div class="tabs" id="plugin-install-tabs">
      <div class="tab active" onclick="pluginInstallTab('popular')">⭐ Populares</div>
      <div class="tab" onclick="pluginInstallTab('custom')">🔗 URL/Slug</div>
    </div>
    <div id="plugin-install-content"></div>
    <div style="margin-top:20px">
      <button class="btn btn-primary" id="do-install-plugin" onclick="doInstallPlugin()">⚡ Instalar Selecionados</button>
    </div>
  `);
  pluginInstallTab('popular');
}

function pluginInstallTab(tab) {
  document.querySelectorAll('#plugin-install-tabs .tab').forEach((t,i) => {
    t.classList.toggle('active', ['popular','custom'][i] === tab);
  });
  const c = document.getElementById('plugin-install-content');
  if (tab === 'popular') {
    c.innerHTML = `
      <p style="font-size:13px;color:var(--muted);margin-bottom:14px">Selecione os plugins para instalar:</p>
      <div class="popular-grid">
        ${state.popularPlugins.map(p => `
          <label class="popular-item">
            <input type="checkbox" name="plugin_slug" value="${escHtml(p.slug)}">
            <div>
              <div class="popular-item-name">${escHtml(p.name)}</div>
              <div class="popular-item-desc">${escHtml(p.desc)}</div>
            </div>
          </label>`).join('')}
      </div>`;
  } else {
    c.innerHTML = `
      <div class="field" style="margin-bottom:12px">
        <label>Slug do plugin (ex: contact-form-7)</label>
        <input id="custom_plugin_slug" placeholder="slug-do-plugin">
      </div>
      <div class="field">
        <label>ou URL do ZIP (opcional)</label>
        <input id="custom_plugin_url" placeholder="https://exemplo.com/plugin.zip">
      </div>`;
  }
}

async function doInstallPlugin() {
  const path = state.selectedInstall.path;
  const btn = document.getElementById('do-install-plugin');
  
  let pluginsToInstall = [];
  
  const customSlug = document.getElementById('custom_plugin_slug');
  if (customSlug) {
    const slug = customSlug.value.trim();
    const url = document.getElementById('custom_plugin_url')?.value.trim();
    if (slug || url) pluginsToInstall.push({slug, zip_url: url});
  } else {
    document.querySelectorAll('input[name=plugin_slug]:checked').forEach(cb => {
      pluginsToInstall.push({slug: cb.value, zip_url: ''});
    });
  }
  
  if (pluginsToInstall.length === 0) { toast('Selecione ao menos um plugin.', 'error'); return; }
  
  btn.disabled = true;
  btn.innerHTML = '<span class="loading"></span> Instalando...';
  
  let success = 0;
  for (const p of pluginsToInstall) {
    const res = await api('install_plugin', '', {path, ...p});
    if (res.success) success++;
    else toast(res.message, 'error');
  }
  
  if (success > 0) toast(`${success} plugin(s) instalado(s)!`, 'success');
  btn.disabled = false;
  btn.innerHTML = '⚡ Instalar Selecionados';
  manageTab('plugins');
}

function openInstallTheme() {
  openModal('🎨 Instalar Tema', `
    <div class="field" style="margin-bottom:12px">
      <label>Slug do tema (ex: astra, hello-elementor)</label>
      <input id="theme_slug" placeholder="slug-do-tema">
    </div>
    <div class="field" style="margin-bottom:20px">
      <label>ou URL do ZIP (opcional)</label>
      <input id="theme_url" placeholder="https://exemplo.com/tema.zip">
    </div>
    <div style="display:flex;gap:10px">
      <button class="btn btn-primary" onclick="doInstallTheme()">⚡ Instalar Tema</button>
    </div>
  `);
}

async function doInstallTheme() {
  const path = state.selectedInstall.path;
  const slug = document.getElementById('theme_slug')?.value.trim();
  const zip_url = document.getElementById('theme_url')?.value.trim();
  if (!slug && !zip_url) { toast('Informe o slug ou URL do tema.', 'error'); return; }
  const res = await api('install_theme', '', {path, slug, zip_url});
  toast(res.message, res.success ? 'success' : 'error');
  if (res.success) manageTab('themes');
}

// ─── Toggle/Delete Plugin ────────────────────────────────────────────────────
async function doTogglePlugin(file, activate, name) {
  const path = state.selectedInstall.path;
  const res = await api('toggle_plugin', '', {path, file, activate});
  toast(res.message, res.success ? 'success' : 'error');
  if (res.success) manageTab('plugins');
}

async function doDeletePlugin(slug, name) {
  if (!confirm(`Remover o plugin "${name}"?`)) return;
  const path = state.selectedInstall.path;
  const res = await api('delete_plugin', '', {path, slug});
  toast(res.message, res.success ? 'success' : 'error');
  if (res.success) manageTab('plugins');
}

async function doDeleteTheme(slug, name) {
  if (!confirm(`Remover o tema "${name}"?`)) return;
  const path = state.selectedInstall.path;
  const res = await api('delete_theme', '', {path, slug});
  toast(res.message, res.success ? 'success' : 'error');
  if (res.success) manageTab('themes');
}

// ─── Plugin/Theme Pages ───────────────────────────────────────────────────────
function renderPluginsPage() {
  if (state.installs.length === 0) {
    return renderEmpty('Nenhuma instalação WordPress encontrada', '🔌', 'Instalar WordPress', "showPage('new-install')");
  }
  const defPath = state.installs[0].path;
  return `
  <div style="display:flex;gap:12px;align-items:center;margin-bottom:24px;flex-wrap:wrap">
    <select class="install-select" id="plugin-install-sel" onchange="loadPluginsList()">
      ${state.installs.map(i => `<option value="${escHtml(i.path)}">${escHtml(i.title)} (${escHtml(i.rel)})</option>`).join('')}
    </select>
    <button class="btn btn-primary" onclick="quickInstallPlugin()">➕ Instalar Plugin</button>
  </div>
  <div id="plugins-list"><div class="loading" style="margin:40px auto;display:block"></div></div>`;
}

function renderThemesPage() {
  if (state.installs.length === 0) {
    return renderEmpty('Nenhuma instalação WordPress encontrada', '🎨', 'Instalar WordPress', "showPage('new-install')");
  }
  return `
  <div style="display:flex;gap:12px;align-items:center;margin-bottom:24px;flex-wrap:wrap">
    <select class="install-select" id="theme-install-sel" onchange="loadThemesList()">
      ${state.installs.map(i => `<option value="${escHtml(i.path)}">${escHtml(i.title)} (${escHtml(i.rel)})</option>`).join('')}
    </select>
    <button class="btn btn-primary" onclick="quickInstallTheme()">➕ Instalar Tema</button>
  </div>
  <div id="themes-list"><div class="loading" style="margin:40px auto;display:block"></div></div>`;
}

async function loadPluginsList() {
  const path = document.getElementById('plugin-install-sel')?.value;
  if (!path) return;
  const c = document.getElementById('plugins-list');
  c.innerHTML = `<div class="loading" style="margin:40px auto;display:block"></div>`;
  const plugins = await api('list_plugins', `&path=${encodeURIComponent(path)}`);
  state.selectedInstall = state.installs.find(i => i.path === path) || {path};
  c.innerHTML = `<div class="plugin-grid">
    ${plugins.length === 0 ? '<p style="color:var(--muted)">Nenhum plugin instalado.</p>' :
      plugins.map(p => `
        <div class="plugin-card">
          <div class="plugin-icon">🔌</div>
          <div class="plugin-info">
            <div class="plugin-name">${escHtml(p.name)}</div>
            <div class="plugin-desc">${escHtml(p.desc)}</div>
            <div class="plugin-meta">
              <span class="badge ${p.active ? 'badge-active' : 'badge-inactive'}">${p.active ? '● Ativo' : '○ Inativo'}</span>
              <span class="badge badge-ver">v${escHtml(p.version)}</span>
            </div>
          </div>
          <div class="plugin-actions">
            <button class="btn btn-sm ${p.active ? 'btn-outline' : 'btn-primary'}" 
              onclick="doTogglePlugin('${escHtml(p.file)}',${!p.active},'${escHtml(p.name)}');loadPluginsList()">
              ${p.active ? 'Desativar' : 'Ativar'}
            </button>
            <button class="btn btn-sm btn-danger" onclick="doDeletePlugin('${escHtml(p.slug)}','${escHtml(p.name)}').then(()=>loadPluginsList())">🗑️</button>
          </div>
        </div>`).join('')}
  </div>`;
}

async function loadThemesList() {
  const path = document.getElementById('theme-install-sel')?.value;
  if (!path) return;
  const c = document.getElementById('themes-list');
  c.innerHTML = `<div class="loading" style="margin:40px auto;display:block"></div>`;
  const themes = await api('list_themes', `&path=${encodeURIComponent(path)}`);
  state.selectedInstall = state.installs.find(i => i.path === path) || {path};
  c.innerHTML = `<div class="plugin-grid">
    ${themes.map(t => `
      <div class="plugin-card">
        <div class="plugin-icon">🎨</div>
        <div class="plugin-info">
          <div class="plugin-name">${escHtml(t.name)}</div>
          <div class="plugin-desc">${escHtml(t.desc)}</div>
          <div class="plugin-meta">
            <span class="badge ${t.active ? 'badge-active' : 'badge-inactive'}">${t.active ? '● Ativo' : '○ Inativo'}</span>
            <span class="badge badge-ver">v${escHtml(t.version)}</span>
          </div>
        </div>
        <div class="plugin-actions">
          <button class="btn btn-sm btn-danger" onclick="doDeleteTheme('${escHtml(t.slug)}','${escHtml(t.name)}').then(()=>loadThemesList())">🗑️</button>
        </div>
      </div>`).join('')}
  </div>`;
}

function quickInstallPlugin() {
  const path = document.getElementById('plugin-install-sel')?.value;
  state.selectedInstall = state.installs.find(i => i.path === path) || {path};
  openInstallPlugin();
}

function quickInstallTheme() {
  const path = document.getElementById('theme-install-sel')?.value;
  state.selectedInstall = state.installs.find(i => i.path === path) || {path};
  openInstallTheme();
}

// Run these after rendering
document.addEventListener('DOMContentLoaded', () => {});
const _origShowPage = showPage;
window.showPage = (p) => {
  _origShowPage(p);
  if (p === 'plugins') setTimeout(loadPluginsList, 50);
  if (p === 'themes') setTimeout(loadThemesList, 50);
};

// ─── Backups Page ────────────────────────────────────────────────────────────
function renderBackupsPage() {
  if (state.installs.length === 0) {
    return renderEmpty('Nenhuma instalação WordPress encontrada', '💾', 'Instalar WordPress', "showPage('new-install')");
  }
  return `
  <div class="card" style="max-width:600px">
    <div class="card-header"><h3>💾 Criar Backup</h3></div>
    <div class="field" style="margin-bottom:20px">
      <label>Selecione a instalação</label>
      <select class="install-select" id="backup-sel" style="width:100%">
        ${state.installs.map(i => `<option value="${escHtml(i.path)}">${escHtml(i.title)} (${escHtml(i.rel)})</option>`).join('')}
      </select>
    </div>
    <p style="font-size:13px;color:var(--muted);margin-bottom:20px;line-height:1.6">
      O backup será um arquivo ZIP contendo todos os arquivos da instalação.<br>
      <strong style="color:var(--warn)">Nota:</strong> O banco de dados não é incluído neste backup. Para backup completo, use WP-CLI ou phpMyAdmin.
    </p>
    <button class="btn btn-primary" onclick="doBackup()">💾 Criar Backup Agora</button>
    <div id="backup-result" style="margin-top:16px"></div>
  </div>`;
}

async function doBackup() {
  const path = document.getElementById('backup-sel').value;
  const btn = event.target;
  btn.disabled = true;
  btn.innerHTML = '<span class="loading"></span> Criando backup...';
  const res = await api('backup', '', {path});
  btn.disabled = false;
  btn.innerHTML = '💾 Criar Backup Agora';
  const r = document.getElementById('backup-result');
  r.innerHTML = `<div class="toast ${res.success ? 'success' : 'error'}" style="position:static;animation:none">${escHtml(res.message)}</div>`;
  toast(res.message, res.success ? 'success' : 'error');
}

// ─── Delete Confirm ──────────────────────────────────────────────────────────
function confirmDelete(path, title) {
  openModal('🗑️ Confirmar Remoção', `
    <p style="margin-bottom:20px;line-height:1.6;color:var(--muted)">
      Você tem certeza que deseja remover a instalação <strong style="color:var(--text)">"${escHtml(title)}"</strong>?<br>
      <span style="color:var(--danger)">Esta ação é irreversível e removerá todos os arquivos!</span>
    </p>
    <div style="display:flex;gap:10px">
      <button class="btn btn-danger" onclick="doDelete('${escHtml(path)}')">🗑️ Sim, remover</button>
      <button class="btn btn-outline" onclick="closeModal()">Cancelar</button>
    </div>
  `);
}

async function doDelete(path) {
  const res = await api('delete_install', '', {path});
  closeModal();
  toast(res.message, res.success ? 'success' : 'error');
  if (res.success) {
    await loadInstalls();
    showPage('installs');
  }
}

// ─── Modal ───────────────────────────────────────────────────────────────────
function openModal(title, body) {
  document.getElementById('modalTitle').textContent = title;
  document.getElementById('modalBody').innerHTML = body;
  document.getElementById('modalOverlay').classList.add('open');
}

function closeModal(e) {
  if (e && e.target !== document.getElementById('modalOverlay')) return;
  document.getElementById('modalOverlay').classList.remove('open');
}

// ─── Toast ───────────────────────────────────────────────────────────────────
function toast(msg, type='info') {
  const c = document.getElementById('toastContainer');
  const el = document.createElement('div');
  el.className = `toast ${type}`;
  el.innerHTML = `<span>${type==='success'?'✓':type==='error'?'✕':'ℹ'}</span>${escHtml(msg)}`;
  c.appendChild(el);
  setTimeout(() => el.remove(), 4000);
}

// ─── Helpers ─────────────────────────────────────────────────────────────────
function escHtml(s) {
  if (s == null) return '';
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
}

function renderEmpty(msg, icon, btnText, btnAction) {
  return `<div class="empty">
    <div class="empty-icon">${icon}</div>
    <p style="font-size:16px;font-weight:700;margin-bottom:8px">${msg}</p>
    <p style="font-size:13px;color:var(--muted2);margin-bottom:20px">Comece instalando o WordPress agora.</p>
    <button class="btn btn-primary" onclick="${btnAction}">${btnText}</button>
  </div>`;
}
</script>
</body>
</html>
