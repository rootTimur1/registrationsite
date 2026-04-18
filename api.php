<?php
header('Content-Type: application/json');

define('USERS_DIR', __DIR__ . '/users');
define('USERS_FILE', USERS_DIR . '/users.json');
define('CODE_EXPIRES', 600);

// SMTP настройки для mailcow (бот botmail@nono.ac)
define('SMTP_HOST', '127.0.0.1');
define('SMTP_PORT', 587);
define('SMTP_SECURE', 'tls');
define('SMTP_AUTH', true);
define('SMTP_USER', 'botmail@nono.ac');
define('SMTP_PASS', '123QWEasd');  // ЗАМЕНИ НА РЕАЛЬНЫЙ ПАРОЛЬ!
define('SMTP_FROM', 'botmail@nono.ac');
define('SMTP_FROM_NAME', 'Register Bot');

require_once __DIR__ . '/phpmailer/src/Exception.php';
require_once __DIR__ . '/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/phpmailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (!file_exists(USERS_DIR)) mkdir(USERS_DIR, 0777, true);

function loadUsers() {
    if (!file_exists(USERS_FILE)) return [];
    return json_decode(file_get_contents(USERS_FILE), true) ?? [];
}

function saveUsers($users) {
    file_put_contents(USERS_FILE, json_encode($users, JSON_PRETTY_PRINT));
}

function generateCode() {
    return str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function sendVerificationCode($email, $code) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->Port = SMTP_PORT;
        $mail->SMTPAuth = SMTP_AUTH;
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASS;
        $mail->SMTPSecure = SMTP_SECURE;
        
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            ]
        ];
        
        $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
        $mail->addAddress($email);
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = '=?UTF-8?B?'.base64_encode('Код подтверждения регистрации').'?=';
        $mail->Body = "
            <html>
            <body style='font-family: Arial, sans-serif; text-align: center;'>
                <h2 style='color: #667eea;'>Подтверждение регистрации</h2>
                <p>Ваш код подтверждения:</p>
                <h1 style='font-size: 48px; letter-spacing: 10px; color: #764ba2;'>{$code}</h1>
                <p>Введите этот код на сайте для завершения регистрации.</p>
                <p><strong>Код действителен 10 минут</strong></p>
                <hr>
                <small>Это автоматическое письмо, не отвечайте на него.</small>
            </body>
            </html>
        ";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Mail error: " . $mail->ErrorInfo);
        return false;
    }
}

$data = json_decode(file_get_contents('php://input'), true);
$action = $data['action'] ?? '';

// РЕГИСТРАЦИЯ
if ($action === 'register') {
    $username = trim($data['username'] ?? '');
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';
    
    $users = loadUsers();
    
    if (strlen($username) < 3) exit(json_encode(['success' => false, 'message' => 'Имя слишком короткое']));
    if (strlen($password) < 6) exit(json_encode(['success' => false, 'message' => 'Пароль слишком короткий']));
    
    foreach ($users as $user) {
        if ($user['username'] === $username) exit(json_encode(['success' => false, 'message' => 'Имя занято']));
        if ($user['email'] === $email) exit(json_encode(['success' => false, 'message' => 'Email уже зарегистрирован']));
    }
    
    $code = generateCode();
    $expires = time() + CODE_EXPIRES;
    
    if (!sendVerificationCode($email, $code)) {
        exit(json_encode(['success' => false, 'message' => 'Ошибка отправки письма. Проверьте SMTP']));
    }
    
    $users[] = [
        'username' => $username,
        'email' => $email,
        'password' => password_hash($password, PASSWORD_DEFAULT),
        'verified' => false,
        'code' => $code,
        'code_expires' => $expires,
        'created_at' => date('Y-m-d H:i:s')
    ];
    
    saveUsers($users);
    echo json_encode(['success' => true, 'message' => 'Код отправлен на почту ' . $email]);
    
// ПОВТОРНАЯ ОТПРАВКА
} elseif ($action === 'resend_code') {
    $email = trim($data['email'] ?? '');
    $users = loadUsers();
    
    foreach ($users as $index => $user) {
        if ($user['email'] === $email && !$user['verified']) {
            $newCode = generateCode();
            $users[$index]['code'] = $newCode;
            $users[$index]['code_expires'] = time() + CODE_EXPIRES;
            
            if (sendVerificationCode($email, $newCode)) {
                saveUsers($users);
                echo json_encode(['success' => true, 'message' => 'Код отправлен повторно']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Ошибка отправки']);
            }
            exit;
        }
    }
    echo json_encode(['success' => false, 'message' => 'Пользователь не найден']);
    
// ПРОВЕРКА КОДА
} elseif ($action === 'verify') {
    $email = trim($data['email'] ?? '');
    $code = trim($data['code'] ?? '');
    $users = loadUsers();
    
    foreach ($users as $index => $user) {
        if ($user['email'] === $email && !$user['verified']) {
            if (time() > $user['code_expires']) {
                echo json_encode(['success' => false, 'message' => 'Код истек. Запросите новый']);
                exit;
            }
            
            if ($user['code'] === $code) {
                $users[$index]['verified'] = true;
                unset($users[$index]['code'], $users[$index]['code_expires']);
                saveUsers($users);
                echo json_encode(['success' => true, 'message' => 'Аккаунт подтвержден! Теперь войдите.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Неверный код']);
            }
            exit;
        }
    }
    echo json_encode(['success' => false, 'message' => 'Пользователь не найден']);
    
// ВХОД
} elseif ($action === 'login') {
    $login = trim($data['login'] ?? '');
    $password = $data['password'] ?? '';
    $users = loadUsers();
    
    foreach ($users as $user) {
        if (($user['username'] === $login || $user['email'] === $login) && 
            password_verify($password, $user['password']) && 
            ($user['verified'] ?? false)) {
            echo json_encode([
                'success' => true,
                'message' => 'Вход выполнен',
                'user' => ['username' => $user['username'], 'email' => $user['email']]
            ]);
            exit;
        }
    }
    echo json_encode(['success' => false, 'message' => 'Неверный логин или пароль']);
    
// УДАЛЕНИЕ
} elseif ($action === 'delete') {
    $username = trim($data['username'] ?? '');
    $password = $data['password'] ?? '';
    $users = loadUsers();
    
    foreach ($users as $index => $user) {
        if ($user['username'] === $username && password_verify($password, $user['password'])) {
            array_splice($users, $index, 1);
            saveUsers($users);
            echo json_encode(['success' => true, 'message' => 'Аккаунт удален']);
            exit;
        }
    }
    echo json_encode(['success' => false, 'message' => 'Неверный пароль']);
}
?>
