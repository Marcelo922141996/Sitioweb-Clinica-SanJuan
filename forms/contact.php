<?php
/**
 * Formulario de Contacto - Clinica San Juan
 * Archivo: forms/contact.php
 */

session_start();

// Configuracion
$receiving_email_address = 'Clinicasanjuansrl@gmail.com';

// Verificar libreria PHP Email Form
if (file_exists($php_email_form = '../assets/vendor/php-email-form/php-email-form.php')) {
  include($php_email_form);
} else {
  http_response_code(500);
  echo json_encode(['error' => 'Error interno del servidor']);
  exit;
}

// Solo aceptar POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['error' => 'Metodo no permitido']);
  exit;
}

// Verificar CSRF token
if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) 
    || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
  http_response_code(403);
  echo json_encode(['error' => 'Token de seguridad invalido. Recargue la pagina e intente de nuevo.']);
  exit;
}

// Rate limiting basico (maximo 3 envios por IP cada 5 minutos)
$rate_file = sys_get_temp_dir() . '/contact_rate_' . md5($_SERVER['REMOTE_ADDR']);
$rate_data = [];
if (file_exists($rate_file)) {
  $rate_data = json_decode(file_get_contents($rate_file), true);
}
$now = time();
$rate_data = array_filter($rate_data, fn($t) => $now - $t < 300);
if (count($rate_data) >= 3) {
  http_response_code(429);
  echo json_encode(['error' => 'Ha excedido el limite de envios. Espere unos minutos e intente de nuevo.']);
  exit;
}

// Validar y sanitizar inputs
$name = isset($_POST['name']) ? trim($_POST['name']) : '';
$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$subject = isset($_POST['subject']) ? trim($_POST['subject']) : '';
$message = isset($_POST['message']) ? trim($_POST['message']) : '';

// Validaciones
$errors = [];

if (empty($name) || mb_strlen($name) < 2) {
  $errors[] = 'El nombre debe tener al menos 2 caracteres.';
}

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
  $errors[] = 'Ingrese un correo electronico valido.';
}

if (empty($subject) || mb_strlen($subject) < 3) {
  $errors[] = 'El asunto debe tener al menos 3 caracteres.';
}

if (empty($message) || mb_strlen($message) < 10) {
  $errors[] = 'El mensaje debe tener al menos 10 caracteres.';
}

// Verificar que no contenga cabeceras SMTP (header injection)
$dangerous_headers = ["\r", "\n", "%0a", "%0d", "\r\n"];
foreach ([$name, $email, $subject, $message] as $field) {
  foreach ($dangerous_headers as $char) {
    if (stripos($field, $char) !== false) {
      $errors[] = 'Datos con caracteres no permitidos.';
      break 2;
    }
  }
}

if (!empty($errors)) {
  http_response_code(422);
  echo json_encode(['error' => implode(' ', $errors)]);
  exit;
}

// Sanitizar para uso en email
$name_safe = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
$subject_safe = htmlspecialchars($subject, ENT_QUOTES, 'UTF-8');
$message_safe = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

// Configurar email
$contact = new PHP_Email_Form;
$contact->ajax = true;
$contact->to = $receiving_email_address;
$contact->from_name = $name_safe;
$contact->from_email = $email;
$contact->subject = 'Contacto Web: ' . $subject_safe;

$contact->add_message($name_safe, 'Nombre');
$contact->add_message($email, 'Email');
$contact->add_message($message_safe, 'Mensaje', 10);

// Enviar
$result = $contact->send();

// Registrar envio exitoso para rate limiting
$rate_data[] = $now;
file_put_contents($rate_file, json_encode($rate_data));

// Regenerar CSRF token
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

echo $result;
?>
