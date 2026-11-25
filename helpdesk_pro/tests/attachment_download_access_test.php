<?php
declare(strict_types=1);

namespace App\Models {
    final class User
    {
        public static function find(int $id): ?array
        {
            return match ($id) {
                1 => ['id' => 1, 'name' => 'Propriétaire', 'role' => 'employe', 'is_active' => 1],
                2 => ['id' => 2, 'name' => 'Technicien autorisé', 'role' => 'technician', 'is_active' => 1],
                3 => ['id' => 3, 'name' => 'Technicien non autorisé', 'role' => 'technician', 'is_active' => 1],
                4 => ['id' => 4, 'name' => 'Administrateur', 'role' => 'admin', 'is_active' => 1],
                5 => ['id' => 5, 'name' => 'Autre employé', 'role' => 'employe', 'is_active' => 1],
                default => null,
            };
        }
    }

    final class Attachment
    {
        public static function find(int $id): ?array
        {
            if (!in_array($id, [42, 43], true)) {
                return null;
            }

            return [
                'id' => $id,
                'ticket_id' => $id === 42 ? 10 : 11,
                'stored_name' => 'download-access-fixture.txt',
                'original_name' => 'fixture.txt',
            ];
        }
    }

    final class Ticket
    {
        public static function find(int $id, ?array $user = null): ?array
        {
            if (!in_array($id, [10, 11], true) || !$user) {
                return null;
            }

            $allowed = match ($user['role']) {
                'employe' => (int) $user['id'] === 1,
                'technician' => $id === 11 || (int) $user['id'] === 2,
                'admin' => true,
                default => false,
            };

            return $allowed ? ['id' => 10] : null;
        }
    }
}

namespace {
    if (PHP_SAPI === 'cli-server') {
        require __DIR__ . '/../public/index.php';
        return;
    }

    $projectRoot = dirname(__DIR__);
    $uploadDirectory = $projectRoot . '/private/uploads';
    $privateDirectory = dirname($uploadDirectory);
    $fixturePath = $uploadDirectory . '/download-access-fixture.txt';
    $createdDirectory = !is_dir($uploadDirectory);
    $createdParentDirectory = !is_dir($privateDirectory);

    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0700, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('Impossible de créer le répertoire temporaire des pièces jointes.');
    }
    if (file_put_contents($fixturePath, 'private-download-fixture') === false) {
        throw new RuntimeException('Impossible de créer le fichier temporaire de test.');
    }

    $serverSocket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
    if (!$serverSocket) {
        unlink($fixturePath);
        if ($createdDirectory) {
            rmdir($uploadDirectory);
        }
        if ($createdParentDirectory) {
            rmdir($privateDirectory);
        }
        throw new RuntimeException('Impossible de réserver un port de test : ' . $errorMessage, $errorCode);
    }
    $address = stream_socket_get_name($serverSocket, false);
    fclose($serverSocket);
    $port = (int) substr(strrchr($address, ':'), 1);

    $server = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $projectRoot . '/public', __FILE__],
        [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'a'],
            2 => ['file', '/dev/null', 'a'],
        ],
        $pipes
    );
    if (!is_resource($server)) {
        unlink($fixturePath);
        if ($createdDirectory) {
            rmdir($uploadDirectory);
        }
        if ($createdParentDirectory) {
            rmdir($privateDirectory);
        }
        throw new RuntimeException('Impossible de démarrer le serveur PHP de test.');
    }

    try {
        $baseUrl = 'http://127.0.0.1:' . $port;
        $ready = false;
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $socket = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.1);
            if ($socket) {
                fclose($socket);
                $ready = true;
                break;
            }
            usleep(100000);
        }
        if (!$ready) {
            throw new RuntimeException('Le serveur PHP de test ne répond pas.');
        }

        $sessions = [];
        foreach ([1, 2, 3, 4, 5] as $userId) {
            $sessionId = bin2hex(random_bytes(16));
            session_id($sessionId);
            session_start();
            $_SESSION['user'] = ['id' => $userId, 'role' => App\Models\User::find($userId)['role']];
            session_write_close();
            $sessions[$userId] = $sessionId;
        }

        $request = static function (string $path, ?string $sessionId = null) use ($baseUrl): array {
            $headers = [];
            if ($sessionId !== null) {
                $headers[] = 'Cookie: ' . session_name() . '=' . $sessionId;
            }
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => implode("\r\n", $headers),
                    'ignore_errors' => true,
                    'follow_location' => 0,
                    'timeout' => 3,
                ],
            ]);
            $body = file_get_contents($baseUrl . $path, false, $context);
            $responseHeaders = $http_response_header ?? [];
            preg_match('/\s(\d{3})\s/', $responseHeaders[0] ?? '', $statusMatch);
            $location = null;
            foreach ($responseHeaders as $header) {
                if (stripos($header, 'Location:') === 0) {
                    $location = trim(substr($header, strlen('Location:')));
                }
            }

            return [(int) ($statusMatch[1] ?? 0), $body === false ? '' : $body, $location, implode("\n", $responseHeaders)];
        };

        $cases = [
            'non connecté redirigé vers la connexion' => [
                $request('/?action=download&id=42'),
                static fn(array $response): bool => $response[0] === 302 && $response[2] === '?action=login' && !str_contains($response[1], 'private-download-fixture'),
            ],
            'propriétaire autorisé' => [
                $request('/?action=download&id=42', $sessions[1]),
                static fn(array $response): bool => $response[0] === 200 && $response[1] === 'private-download-fixture',
            ],
            'autre employé refusé' => [
                $request('/?action=download&id=42', $sessions[5]),
                static fn(array $response): bool => $response[0] === 403 && !str_contains($response[1], 'private-download-fixture'),
            ],
            'technicien autorisé' => [
                $request('/?action=download&id=42', $sessions[2]),
                static fn(array $response): bool => $response[0] === 200 && $response[1] === 'private-download-fixture',
            ],
            'technicien autorisé sur un ticket disponible' => [
                $request('/?action=download&id=43', $sessions[3]),
                static fn(array $response): bool => $response[0] === 200 && $response[1] === 'private-download-fixture',
            ],
            'technicien non autorisé refusé' => [
                $request('/?action=download&id=42', $sessions[3]),
                static fn(array $response): bool => $response[0] === 403 && !str_contains($response[1], 'private-download-fixture'),
            ],
            'administrateur autorisé' => [
                $request('/?action=download&id=42', $sessions[4]),
                static fn(array $response): bool => $response[0] === 200 && $response[1] === 'private-download-fixture',
            ],
            'chemin physique absent de la réponse' => [
                $request('/?action=download&id=42', $sessions[1]),
                static fn(array $response): bool => !str_contains($response[1] . $response[3], $fixturePath),
            ],
            'fichier privé non servi directement' => [
                $request('/private/uploads/download-access-fixture.txt'),
                static fn(array $response): bool => !str_contains($response[1], 'private-download-fixture'),
            ],
        ];

        $failed = 0;
        foreach ($cases as $name => [$response, $assertion]) {
            $passed = $assertion($response);
            echo ($passed ? 'OK' : 'ÉCHEC') . ' - ' . $name . PHP_EOL;
            if (!$passed) {
                $failed++;
                echo '  HTTP ' . $response[0] . '; réponse non conforme.' . PHP_EOL;
            }
        }

        if ($failed > 0) {
            exit(1);
        }
    } finally {
        proc_terminate($server);
        proc_close($server);
        unlink($fixturePath);
        if ($createdDirectory) {
            rmdir($uploadDirectory);
        }
        if ($createdParentDirectory) {
            rmdir($privateDirectory);
        }
    }
}
