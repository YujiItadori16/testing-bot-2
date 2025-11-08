<?php
// --- Basic config (env overrides supported) ---
$BOT_TOKEN = getenv('BOT_TOKEN') ?: '8414663284:AAExqnEn6L8dy5GKB0P3Wnv3rIBvAa5CoLY';
$CHANNEL1_USERNAME = getenv('CHANNEL1_USERNAME') ?: 'doraemon_movies_in_hindii';
$CHANNEL2_USERNAME = getenv('CHANNEL2_USERNAME') ?: 'jackie_chan_adventures_in_hindi';
$CONTACT_URL = getenv('CONTACT_URL') ?: 'https://t.me/rk_production_house';

$API_URL = "https://api.telegram.org/bot{$BOT_TOKEN}/";
$CHANNEL1_LINK = "https://t.me/" . $CHANNEL1_USERNAME;
$CHANNEL2_LINK = "https://t.me/" . $CHANNEL2_USERNAME;

// Storage file for simple state (who has completed the join)
$USERS_FILE = __DIR__ . '/users.json';
if (!file_exists($USERS_FILE)) {
    file_put_contents($USERS_FILE, json_encode(new stdClass(), JSON_PRETTY_PRINT));
    @chmod($USERS_FILE, 0664);
}

// ------------- Helpers -------------
function log_error($msg) {
    error_log("[" . date('c') . "] " . $msg . "\n", 3, __DIR__ . "/error.log");
}

function tg_api($method, $params = []) {
    global $API_URL;
    $ch = curl_init($API_URL . $method);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params));
    $res = curl_exec($ch);
    if ($res === false) {
        log_error("cURL error: " . curl_error($ch));
    }
    curl_close($ch);
    return json_decode($res, true);
}

function send_message($chat_id, $text, $reply_markup = null, $parse_mode = null) {
    $payload = [
        'chat_id' => $chat_id,
        'text' => $text
    ];
    if ($reply_markup) $payload['reply_markup'] = $reply_markup;
    if ($parse_mode) $payload['parse_mode'] = $parse_mode;
    return tg_api('sendMessage', $payload);
}

function answer_callback($callback_query_id, $text = "", $alert = false) {
    return tg_api('answerCallbackQuery', [
        'callback_query_id' => $callback_query_id,
        'text' => $text,
        'show_alert' => $alert
    ]);
}

function get_member_ok($username, $user_id) {
    // Check if a user is a member of a public channel by username
    $res = tg_api('getChatMember', [
        'chat_id' => '@' . $username,
        'user_id' => $user_id
    ]);
    if (!isset($res['ok']) || !$res['ok']) {
        return false;
    }
    $status = $res['result']['status'] ?? '';
    // "restricted" object may have is_member; be permissive
    if ($status === 'creator' || $status === 'administrator' || $status === 'member') return true;
    if ($status === 'restricted' && ($res['result']['is_member'] ?? false)) return true;
    return false;
}

function load_users() {
    global $USERS_FILE;
    $fp = fopen($USERS_FILE, 'c+');
    if (!$fp) return [];
    flock($fp, LOCK_SH);
    $contents = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    $data = json_decode($contents ?: "{}", true);
    return is_array($data) ? $data : [];
}

function save_users($data) {
    global $USERS_FILE;
    $fp = fopen($USERS_FILE, 'c+');
    if (!$fp) return false;
    flock($fp, LOCK_EX);
    ftruncate($fp, 0);
    fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return true;
}

function get_base_url() {
    // Build https base URL (works on Render)
    $proto = (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) ? $_SERVER['HTTP_X_FORWARDED_PROTO'] : (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $path = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/');
    return $proto . '://' . $host . ($path ? $path : '');
}

function set_webhook_here() {
    global $API_URL;
    $url = get_base_url() . '/'; // index.php at root
    return tg_api('setWebhook', ['url' => $url]);
}

function start_keyboard() {
    global $CHANNEL1_LINK, $CHANNEL2_LINK;
    return [
        'inline_keyboard' => [
            [
                ['text' => 'Channel 1', 'url' => $CHANNEL1_LINK],
                ['text' => 'Channel 2', 'url' => $CHANNEL2_LINK],
            ],
            [
                ['text' => 'Try again', 'callback_data' => 'check_join']
            ]
        ]
    ];
}

function contact_keyboard() {
    global $CONTACT_URL;
    return [
        'inline_keyboard' => [
            [
                ['text' => 'Contact', 'url' => $CONTACT_URL]
            ]
        ]
    ];
}

// ------------- Simple router -------------
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = $_SERVER['REQUEST_URI'] ?? '/';

if ($method === 'GET') {
    // Utility endpoint: /setWebhook to point Telegram to this URL
    if (strpos($uri, 'setWebhook') !== false) {
        $res = set_webhook_here();
        header('Content-Type: application/json');
        echo json_encode($res, JSON_PRETTY_PRINT);
        exit;
    }
    // Health check
    header('Content-Type: text/plain');
    echo "OK";
    exit;
}

// From here on, treat as Telegram webhook (POST with JSON)
$update = json_decode(file_get_contents('php://input'), true);

if (!$update) {
    http_response_code(400);
    echo 'No update';
    exit;
}

// Handle message updates
if (isset($update['message'])) {
    $msg = $update['message'];
    $chat_id = $msg['chat']['id'];
    $user_id = $msg['from']['id'];
    $text = trim($msg['text'] ?? '');

    if (strpos($text, '/start') === 0) {
        // Store that user started
        $users = load_users();
        $users[(string)$user_id] = [
            'started_at' => time(),
            'joined_ok' => $users[(string)$user_id]['joined_ok'] ?? false
        ];
        save_users($users);

        send_message($chat_id, "Join the given channels first", start_keyboard());
    } else {
        // Optional: nudge on any other message
        send_message($chat_id, "Please use /start to begin.", start_keyboard());
    }
    exit;
}

// Handle button presses
if (isset($update['callback_query'])) {
    $cb = $update['callback_query'];
    $data = $cb['data'] ?? '';
    $from = $cb['from'];
    $user_id = $from['id'];
    $chat_id = $cb['message']['chat']['id'];
    $callback_id = $cb['id'];

    if ($data === 'check_join') {
        $ok1 = get_member_ok($GLOBALS['CHANNEL1_USERNAME'], $user_id);
        $ok2 = get_member_ok($GLOBALS['CHANNEL2_USERNAME'], $user_id);

        if ($ok1 && $ok2) {
            // Mark user as joined
            $users = load_users();
            $users[(string)$user_id] = [
                'started_at' => $users[(string)$user_id]['started_at'] ?? time(),
                'joined_ok' => true,
                'verified_at' => time()
            ];
            save_users($users);

            answer_callback($callback_id, "You're verified!", false);
            send_message($chat_id, "Contact the admin for premium", contact_keyboard());
        } else {
            $missing = [];
            if (!$ok1) $missing[] = 'Channel 1';
            if (!$ok2) $missing[] = 'Channel 2';
            $msg = "Please join both channels first";
            if (!empty($missing)) $msg .= " (" . implode(' & ', $missing) . ")";
            answer_callback($callback_id, $msg, true);
        }
    } else {
        answer_callback($callback_id, "Unknown action");
    }
    exit;
}

// Fallback
http_response_code(200);
echo "OK";
