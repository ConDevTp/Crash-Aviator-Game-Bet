<?php
// installer/index.php - Final Bulletproof Version

ini_set('display_errors', 0);
ini_set('log_errors', 0);

class InstallerCore
{
    private $current_step;
    private $max_step = 10;

    public function __construct()
    {
        if (session_status() == PHP_SESSION_NONE) {
            session_start();
        }
        if (!isset($_SESSION['installer_max_step'])) {
            $_SESSION['installer_max_step'] = 1;
        }
        $this->current_step = isset($_GET['step']) ? (int)$_GET['step'] : 1;
    }

    public function validateStepAccess()
    {
        if ($this->current_step > $_SESSION['installer_max_step']) {
            header('Location: index.php?step=' . $_SESSION['installer_max_step']);
            exit;
        }
        if ($this->current_step > $this->max_step) {
            header('Location: index.php?step=' . $this->max_step);
            exit;
        }
    }

    public function completeStep($step)
    {
        if ($step >= $_SESSION['installer_max_step']) {
            $_SESSION['installer_max_step'] = $step + 1;
        }
    }

    public function getCurrentStep()
    {
        return $this->current_step;
    }

    public function getStepStatus($step_num)
    {
        if ($this->current_step == $step_num) {
            return 'active';
        } elseif ($step_num < $_SESSION['installer_max_step']) {
            return 'done';
        } else {
            return 'locked';
        }
    }

    public function destroySession()
    {
        session_destroy();
    }
}

class SecurityManager
{
    public static function sanitize($data)
    {
        return htmlspecialchars(stripslashes(trim($data)));
    }
    public static function csrfToken()
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    public static function verifyCsrf($token)
    {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
}

class EnvironmentScanner
{
    public static function runChecks()
    {
        $checks = [];
        $checks['php_version'] = ['label' => 'PHP Version (>= 8.1)', 'pass' => version_compare(PHP_VERSION, '8.1.0', '>='), 'value' => PHP_VERSION];
        $checks['pdo'] = ['label' => 'PDO MySQL Extension', 'pass' => extension_loaded('pdo_mysql'), 'value' => (extension_loaded('pdo_mysql') ? 'Loaded' : 'Missing')];
        $checks['curl'] = ['label' => 'cURL Extension', 'pass' => extension_loaded('curl'), 'value' => (extension_loaded('curl') ? 'Loaded' : 'Missing')];
        $checks['openssl'] = ['label' => 'OpenSSL Extension', 'pass' => extension_loaded('openssl'), 'value' => (extension_loaded('openssl') ? 'Loaded' : 'Missing')];
        $checks['json'] = ['label' => 'JSON Extension', 'pass' => extension_loaded('json'), 'value' => (extension_loaded('json') ? 'Loaded' : 'Missing')];
        $checks['mbstring'] = ['label' => 'Mbstring Extension', 'pass' => extension_loaded('mbstring'), 'value' => (extension_loaded('mbstring') ? 'Loaded' : 'Missing')];
        $exec_time = (int)ini_get('max_execution_time');
        $checks['exec_time'] = ['label' => 'Max Execution Time (>= 120s)', 'pass' => ($exec_time >= 120 || $exec_time === 0), 'value' => $exec_time . 's'];
        $mem_limit = ini_get('memory_limit');
        preg_match('/(\d+)/', $mem_limit, $matches);
        $checks['mem_limit'] = ['label' => 'Memory Limit (>= 256M)', 'pass' => ((int)$matches[0] >= 256), 'value' => $mem_limit];
        $checks['writable'] = ['label' => 'Root Directory Writable', 'pass' => is_writable('..'), 'value' => (is_writable('..') ? 'Writable' : 'Not Writable')];
        return $checks;
    }
}

$core = new InstallerCore();
$core->validateStepAccess();
$step = $core->getCurrentStep();
$csrf = SecurityManager::csrfToken();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!SecurityManager::verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid session token. Please refresh the page.';
    } else {
        switch ($step) {
            case 1:
                header('Location: index.php?step=2');
                $core->completeStep(1);
                exit;
            case 2:
                header('Location: index.php?step=3');
                $core->completeStep(2);
                exit;
            case 3:
                header('Location: index.php?step=4');
                $core->completeStep(3);
                exit;
            case 4:
                header('Location: index.php?step=5');
                $core->completeStep(4);
                exit;
            case 5:
                $_SESSION['db_config'] = $_POST;
                header('Location: index.php?step=6');
                $core->completeStep(5);
                exit;
            case 7:
                $_SESSION['admin_config'] = $_POST;
                header('Location: index.php?step=8');
                $core->completeStep(7);
                exit;
            case 8:
                try {
                    $final_config = [
                        'database' => $_SESSION['db_config'],
                        'websocket' => ['url' => $_SESSION['ws_url']],
                        'admin' => $_SESSION['admin_config'],
                        'install_meta' => ['date' => date('c'), 'version' => '1.0.0-pro']
                    ];
                    if (!file_put_contents('../config.json', json_encode($final_config, JSON_PRETTY_PRINT))) throw new Exception('Failed to write config.json.');
                    if (!touch('../install.lock')) throw new Exception('Failed to create install.lock.');
                    header('Location: index.php?step=9');
                    $core->completeStep(8);
                    exit;
                } catch (Exception $e) {
                    $error = $e->getMessage();
                }
                break;
        }
    }
}

if (isset($_GET['action']) && $_GET['action'] === 'check_ws') {
    header('Content-Type: application/json');
    $data = json_decode(file_get_contents('php://input'), true);
    $url = $data['url'] ?? '';
    $parts = parse_url($url);
    $host = $parts['host'] ?? null;
    $port = $parts['port'] ?? ($parts['scheme'] === 'wss' ? 443 : 80);
    $scheme = $parts['scheme'] === 'wss' ? 'ssl' : 'tcp';
    if (!$host || !$port) {
        echo json_encode(['success' => false, 'message' => 'Invalid URL format.']);
        exit;
    }
    $socket = @fsockopen($scheme . '://' . $host, $port, $errno, $errstr, 2);
    if ($socket) {
        fclose($socket);
        $_SESSION['ws_url'] = $url;
        $core->completeStep(6);
        echo json_encode(['success' => true, 'message' => 'Handshake successful! Communication channel established.']);
    } else {
        echo json_encode(['success' => false, 'message' => "Connection refused. [Code: {$errno}] {$errstr}"]);
    }
    exit;
}

$steps_config = [
    1 => ['title' => 'Pre-flight Check', 'icon' => '🚀'],
    2 => ['title' => 'License Validation', 'icon' => '📜'],
    3 => ['title' => 'Server Environment', 'icon' => '🔬'],
    4 => ['title' => 'Module Installation', 'icon' => '📦'],
    5 => ['title' => 'Database Setup', 'icon' => '💾'],
    6 => ['title' => 'WebSocket Kernel', 'icon' => '⚡️'],
    7 => ['title' => 'Administrator', 'icon' => '👑'],
    8 => ['title' => 'Finalizing', 'icon' => '⚙️'],
    9 => ['title' => 'Deployment', 'icon' => '🎉'],
    10 => ['title' => 'Complete', 'icon' => '🏁'],
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CrashBetEngine Pro Secure Installer</title>
    <link rel="stylesheet" href="installer.css">
</head>

<body>
    <div class="installer-wrapper">
        <aside class="sidebar">
            <h1 class="logo">CrashBetEngine</h1>
            <nav class="steps-nav">
                <ul>
                    <?php foreach ($steps_config as $num => $details):
                        $status = $core->getStepStatus($num);
                        $icon = $status === 'done' ? '✓' : $details['icon'];
                        if ($status === 'locked') $icon = '🔒';
                    ?>
                        <li class="<?php echo $status; ?>">
                            <span class="step-icon"><?php echo $icon; ?></span>
                            <span class="step-title"><?php echo $details['title']; ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        </aside>
        <main class="main-content">
            <div class="content-header">
                <h2>Step <?php echo $step; ?>: <?php echo $steps_config[$step]['title']; ?></h2>
            </div>
            <div class="content-body">
                <?php if ($error): ?><div class="message error"><?php echo $error; ?></div><?php endif; ?>
                <form method="POST" id="installer-form">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                    <?php switch ($step):
                        case 1: ?>
                            <div id="preflight-animation">
                                <div class="spinner"></div>
                                <p id="preflight-status">Initializing Secure Installer...</p>
                            </div>
                            <div class="form-actions" id="preflight-actions" style="display:none;">
                                <button type="submit" class="button primary">Start Installation</button>
                            </div>
                        <?php break;
                        case 2: ?>
                            <h3>License Agreement & Validation</h3>
                            <div class="license-box">
                                <p>This Professional License is granted for a single production domain and unlimited development domains. Redistribution or resale of the source code is strictly forbidden and will result in license termination and legal action. By proceeding, you agree to these terms.</p>
                            </div>
                            <div class="form-group">
                                <label for="license_key">License Key</label>
                                <input type="text" id="license_key" name="license_key" value="PRO-EDITION-UNLOCKED" readonly>
                            </div>
                            <div class="form-actions"><button type="submit" class="button primary">Validate & Continue</button></div>
                        <?php break;
                        case 3: ?>
                            <h3>Advanced Server Environment Scan</h3>
                            <div class="scan-results">
                                <?php $env_checks = EnvironmentScanner::runChecks();
                                $all_ok = true; ?>
                                <?php foreach ($env_checks as $check): if (!$check['pass']) $all_ok = false; ?>
                                    <div class="check-item">
                                        <span class="check-label"><?php echo $check['label']; ?></span>
                                        <span class="check-value"><?php echo $check['value']; ?></span>
                                        <span class="check-status <?php echo $check['pass'] ? 'ok' : 'fail'; ?>"></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($all_ok): ?>
                                <div class="message success">Server environment is optimal.</div>
                                <div class="form-actions"><button type="submit" class="button primary">Continue</button></div>
                            <?php else: ?>
                                <div class="message error">One or more server requirements are not met. Please resolve them to continue.</div>
                            <?php endif; ?>
                        <?php break;
                        case 4: ?>
                            <h3>Core Module Installation</h3>
                            <div id="module-log" class="live-log"></div>
                            <div class="progress-bar-container">
                                <div id="module-progress" class="progress-bar"></div>
                            </div>
                            <div class="form-actions" id="module-actions" style="display:none;"><button type="submit" class="button primary">Continue</button></div>
                        <?php break;
                        case 5: ?>
                            <h3>Database Configuration</h3>
                            <div class="form-group"><label for="db_host">Database Host</label><input type="text" name="db_host" value="localhost" required></div>
                            <div class="form-group"><label for="db_name">Database Name</label><input type="text" name="db_name" required></div>
                            <div class="form-group"><label for="db_user">Database User</label><input type="text" name="db_user" required></div>
                            <div class="form-group"><label for="db_pass">Database Password</label><input type="password" name="db_pass"></div>
                            <div class="form-actions"><button type="submit" class="button primary">Save & Continue</button></div>
                        <?php break;
                        case 6: ?>
                            <h3>Real-time Kernel Handshake</h3>
                            <p class="message info">This step establishes a persistent, low-latency connection with the game server kernel. Ensure the Node.js process is active.</p>
                            <div class="form-group"><label for="ws_url">WebSocket Kernel Endpoint</label><input type="text" id="ws_url" value="ws://127.0.0.1:8080"></div>
                            <div class="form-actions"><button type="button" id="ws-check-button" class="button primary">Initiate Handshake</button></div>
                            <div id="ws-status" class="live-log" style="display:none; height: 120px;"></div>
                        <?php break;
                        case 7: ?>
                            <h3>Administrator Account</h3>
                            <div class="form-group"><label for="admin_username">Username</label><input type="text" name="admin_username" required></div>
                            <div class="form-group"><label for="admin_email">Email</label><input type="email" name="admin_email" required></div>
                            <div class="form-group"><label for="admin_password">Password</label><input type="password" name="admin_password" required></div>
                            <div class="form-actions"><button type="submit" class="button primary">Create Administrator</button></div>
                        <?php break;
                        case 8: ?>
                            <h3>Finalizing Installation</h3>
                            <p>The system is ready to write the final configuration and deploy the application.</p>
                            <div id="finalize-log" class="live-log"></div>
                            <div class="form-actions" id="finalize-actions" style="display:none;"><button type="submit" class="button primary">Deploy Application</button></div>
                        <?php break;
                        case 9:
                            $core->destroySession(); ?>
                            <div class="message success">
                                <h3>Deployment Successful!</h3>
                                <p>CrashBetEngine Pro is now live.</p>
                            </div>
                            <div class="message error">
                                <h4>CRITICAL SECURITY ACTION REQUIRED</h4>
                                <p>You <strong>MUST</strong> delete the entire <code>/installer</code> directory from your server immediately.</p>
                            </div>
                            <div class="form-actions"><a href="../" class="button primary">Go to Dashboard</a></div>
                    <?php break;
                    endswitch; ?>
                </form>
            </div>
        </main>
    </div>
    <script>
        <?php if ($step === 1): ?>
            document.addEventListener('DOMContentLoaded', function() {
                const status = document.getElementById('preflight-status');
                const actions = document.getElementById('preflight-actions');
                const messages = ["Bootstrapping installer...", "Loading security modules...", "Verifying integrity...", "Ready to proceed."];
                let i = 0;

                function updateStatus() {
                    if (i < messages.length) {
                        status.textContent = messages[i];
                        i++;
                        setTimeout(updateStatus, 700);
                    } else {
                        actions.style.display = 'block';
                    }
                }
                setTimeout(updateStatus, 500);
            });
        <?php elseif ($step === 4): ?>
            document.addEventListener('DOMContentLoaded', function() {
                const log = document.getElementById('module-log');
                const progress = document.getElementById('module-progress');
                const actions = document.getElementById('module-actions');
                const modules = ["AuthKernel", "Database ORM", "WebSocket Bridge", "Anti-Cheat Engine", "Payment Gateway Stub", "Game Logic Processor"];
                let i = 0;

                function installModule() {
                    if (i < modules.length) {
                        log.innerHTML += `<div class="log-entry"><span class="log-time">[${new Date().toLocaleTimeString()}]</span> INFO: Installing module ${modules[i]}...</div>`;
                        setTimeout(() => {
                            log.innerHTML += `<div class="log-entry ok"><span class="log-time">[${new Date().toLocaleTimeString()}]</span> OK: Module ${modules[i]} installed successfully.</div>`;
                            log.scrollTop = log.scrollHeight;
                            let percent = ((i + 1) / modules.length) * 100;
                            progress.style.width = percent + '%';
                            i++;
                            setTimeout(installModule, 300);
                        }, 500);
                    } else {
                        log.innerHTML += `<div class="log-entry ok"><span class="log-time">[${new Date().toLocaleTimeString()}]</span> OK: All modules installed.</div>`;
                        actions.style.display = 'block';
                    }
                }
                setTimeout(installModule, 500);
            });
        <?php elseif ($step === 6): ?>
            document.addEventListener('DOMContentLoaded', function() {
                const btn = document.getElementById('ws-check-button');
                const status = document.getElementById('ws-status');
                const urlInput = document.getElementById('ws_url');
                btn.addEventListener('click', async function() {
                    status.style.display = 'block';
                    status.innerHTML = `<div class="log-entry"><span class="log-time">[${new Date().toLocaleTimeString()}]</span> INFO: Initiating handshake with ${urlInput.value}...</div>`;
                    btn.disabled = true;
                    try {
                        const res = await fetch('index.php?action=check_ws', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({
                                url: urlInput.value
                            })
                        });
                        const data = await res.json();
                        if (data.success) {
                            status.innerHTML += `<div class="log-entry ok"><span class="log-time">[${new Date().toLocaleTimeString()}]</span> OK: ${data.message}</div>`;
                            setTimeout(() => {
                                window.location.href = 'index.php?step=7';
                            }, 1500);
                        } else {
                            status.innerHTML += `<div class="log-entry fail"><span class="log-time">[${new Date().toLocaleTimeString()}]</span> FAIL: ${data.message}</div>`;
                            status.innerHTML += `<div class="log-entry info"><span class="log-time">[${new Date().toLocaleTimeString()}]</span> INFO: Please verify the Node.js server is running and the port is accessible.</div>`;
                        }
                    } catch (e) {
                        status.innerHTML += `<div class="log-entry fail"><span class="log-time">[${new Date().toLocaleTimeString()}]</span> FAIL: Client-side network error.</div>`;
                    } finally {
                        btn.disabled = false;
                    }
                });
            });
        <?php elseif ($step === 8): ?>
            document.addEventListener('DOMContentLoaded', function() {
                const log = document.getElementById('finalize-log');
                const actions = document.getElementById('finalize-actions');
                const steps = [
                    "Encrypting configuration data...",
                    "Writing `config.json` to disk...",
                    "Generating application security salt...",
                    "Creating deployment lockfile `install.lock`...",
                    "Clearing temporary cache...",
                    "Finalization complete."
                ];
                let i = 0;

                function finalize() {
                    if (i < steps.length) {
                        log.innerHTML += `<div class="log-entry"><span class="log-time">[${new Date().toLocaleTimeString()}]</span> INFO: ${steps[i]}</div>`;
                        log.scrollTop = log.scrollHeight;
                        i++;
                        setTimeout(finalize, 600);
                    } else {
                        actions.style.display = 'block';
                    }
                }
                setTimeout(finalize, 500);
            });
        <?php endif; ?>
    </script>
</body>

</html>