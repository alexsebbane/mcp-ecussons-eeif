<?php
declare(strict_types=1);
/*
 * Serveur MCP des écussons des groupes locaux (lecture seule) : https://…/mcp.php
 * Logique et outils : app/mcp.php. Réglages : section [mcp] de livre.ini.
 * Transport « Streamable HTTP » sans session : le client envoie chaque message JSON-RPC en POST
 * et reçoit la réponse en application/json (pas de flux SSE, pas de GET).
 */
require __DIR__ . '/../app/lib.php';
require __DIR__ . '/../app/mcp.php';

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
// CORS : utilisable depuis un client MCP dans un navigateur, quel que soit son site. Sans risque ici : lecture seule,
// données publiques, pas de cookie (le jeton éventuel passe par l'en-tête Authorization, jamais envoyé tout seul).
header('Access-Control-Allow-Origin: *');
header('Access-Control-Expose-Headers: Mcp-Session-Id, Mcp-Protocol-Version, WWW-Authenticate, Retry-After');

function mcp_sortir(int $code, ?array $corps = null): never
{
    http_response_code($code);
    if ($corps !== null) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

if (!conf('mcp', 'actif', false)) { mcp_sortir(404); }

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    // requête de contrôle CORS du navigateur, avant le vrai POST : ni jeton ni limite
    header('Allow: POST, OPTIONS');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Accept, Authorization, Mcp-Session-Id, Mcp-Protocol-Version, Last-Event-ID');
    header('Access-Control-Max-Age: 86400');
    mcp_sortir(204);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    // pas de flux serveur → client (GET) ni de session à fermer (DELETE)
    header('Allow: POST, OPTIONS');
    mcp_sortir(405);
}
if (!mcp_autorise()) {
    header('WWW-Authenticate: Bearer realm="ecussons-groupes-locaux"');
    mcp_sortir(401, mcp_erreur_rpc(null, -32001, 'Jeton manquant ou invalide'));
}
if (mcp_limite_atteinte()) {
    header('Retry-After: 60');
    mcp_sortir(429, mcp_erreur_rpc(null, -32002, 'Trop de requêtes : réessayer dans une minute'));
}

$brut = (string) file_get_contents('php://input', false, null, 0, 1048576);
try {
    $message = json_decode($brut, true, 64, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    mcp_sortir(400, mcp_erreur_rpc(null, -32700, 'JSON illisible'));
}

// un lot (tableau de messages, versions 2025-03-26 et antérieures) ou un seul message
if (is_array($message) && array_is_list($message) && $message !== []) {
    $reponses = array_values(array_filter(array_map('mcp_message', $message)));
    $reponses ? mcp_sortir(200, $reponses) : mcp_sortir(202);
}
$reponse = mcp_message($message);
$reponse === null ? mcp_sortir(202) : mcp_sortir(200, $reponse);
