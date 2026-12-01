
<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';

// Solo SUPERADMIN puede crear usuarios
$user = current_user();

if (!$user || $user['rol'] !== 'superadmin') {
    json_response(['error' => 'Acceso denegado. Solo SUPERADMIN puede crear usuarios.'], 403);
}

// Recibir datos
$nombre = trim($_POST['nombre_completo'] ?? '');
$usuario = trim($_POST['nombre_usuario'] ?? '');
$correo = trim($_POST['correo'] ?? '');
$contrasena = $_POST['contrasena'] ?? '';
$rol = $_POST['rol'] ?? 'responsable';

// Validar campos obligatorios
if ($nombre === '' || $usuario === '' || $correo === '' || $contrasena === '') {
    json_response(['error' => 'Todos los campos son obligatorios'], 400);
}

// Validar correo
if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    json_response(['error' => 'El correo electrónico no es válido'], 400);
}

// Validar roles permitidos
$rolesPermitidos = [
    'superadmin',
    'administrador',
    'responsable',
    'visualizador'
];

if (!in_array($rol, $rolesPermitidos, true)) {
    json_response(['error' => 'El rol seleccionado no es válido'], 400);
}

// Validar longitud mínima de contraseña
if (strlen($contrasena) < 8) {
    json_response(['error' => 'La contraseña debe tener al menos 8 caracteres'], 400);
}

try {
    // Verificar que no exista el correo o nombre de usuario
    $stmt = db()->prepare("
        SELECT 1
        FROM gestion_usuarios
        WHERE correo = ? OR nombre_usuario = ?
        LIMIT 1
    ");

    $stmt->execute([$correo, $usuario]);

    if ($stmt->fetch()) {
        json_response([
            'error' => 'El correo o nombre de usuario ya está registrado'
        ], 400);
    }

    // Cifrar contraseña
    $hash = password_hash($contrasena, PASSWORD_DEFAULT);

    if ($hash === false) {
        json_response(['error' => 'No fue posible procesar la contraseña'], 500);
    }

    // Crear usuario
    $stmt = db()->prepare("
        INSERT INTO gestion_usuarios
            (nombre_usuario, correo, hash_contrasena, nombre_completo, rol)
        VALUES (?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $usuario,
        $correo,
        $hash,
        $nombre,
        $rol
    ]);

    json_response([
        'ok' => true,
        'mensaje' => 'Usuario creado correctamente'
    ]);

} catch (PDOException $e) {
    // Evitar mostrar detalles internos de la base de datos
    json_response([
        'error' => 'No fue posible crear el usuario. Verifica que los datos no estén duplicados.'
    ], 500);
}
