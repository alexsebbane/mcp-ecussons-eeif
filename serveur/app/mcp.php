<?php
declare(strict_types=1);
/*
 * Serveur MCP (Model Context Protocol) des écussons des GROUPES LOCAUX, en lecture seule.
 * Point d'entrée : public/mcp.php. Seules les fiches du livre des groupes locaux (insignes.livre = 'groupes-locaux')
 * sont visibles : les fiches du livre national (vendu) et des mises à jour ne sortent jamais par ici.
 * Protocole : JSON-RPC 2.0 sur « Streamable HTTP », sans session (chaque POST reçoit sa réponse en JSON).
 * Réglages : section [mcp] de livre.ini (actif, jeton, requetes_par_minute).
 */

const MCP_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];
const MCP_VERSION_SERVEUR = '1.1.0';
const MCP_LIVRE = 'groupes-locaux';
const MCP_TEXTE_MAX = 20000;   // caractères au plus pour l'histoire d'un groupe

/** Champs utiles à la recherche, avec leur poids. */
const MCP_POIDS = [
    'groupe_local' => 4, 'ville' => 4, 'nom' => 3, 'inscriptions' => 3, 'region' => 2, 'motif' => 2, 'couleurs' => 2,
    'periode' => 2, 'description' => 1, 'forme' => 1, 'categorie' => 1, 'technique' => 1, 'branche' => 1, 'public' => 1,
    'remarques' => 0.5, 'variantes' => 0.5, 'createur' => 1,
];
const MCP_MOTS_VIDES = ['le', 'la', 'les', 'un', 'une', 'des', 'de', 'du', 'et', 'ou', 'au', 'aux', 'avec', 'sans', 'en', 'sur',
    'pour', 'par', 'dans', 'qui', 'que', 'est', 'il', 'elle', 'je', 'cherche', 'ecusson', 'ecussons', 'insigne', 'insignes', 'groupe'];

/* ---------- outils ---------- */

/** Description des outils (réponse à tools/list). */
function mcp_outils(): array
{
    $lecture = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
    $id = ['type' => 'object', 'properties' => ['id' => ['type' => 'string', 'description' => 'Identifiant de la fiche, ex. G-004-01 (majuscules ou minuscules)']],
        'required' => ['id'], 'additionalProperties' => false];
    return [
        [
            'name' => 'rechercher_ecussons',
            'title' => 'Rechercher des écussons de groupes locaux',
            'description' => "Cherche dans les écussons des groupes locaux EEIF (livre des groupes locaux). Mots-clés libres "
                . "(couleurs, motif, inscription, forme, technique…), filtres facultatifs par groupe, ville, région ou année. "
                . "Renvoie les fiches les plus proches, en résumé, de la plus pertinente à la moins pertinente. "
                . "Utiliser ensuite lire_fiche pour le détail et voir_image pour comparer visuellement.",
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                'texte'  => ['type' => 'string', 'description' => 'Mots-clés, ex. « kangourou bleu rond brodé »'],
                'groupe' => ['type' => 'string', 'description' => 'Nom (ou partie du nom) du groupe local'],
                'ville'  => ['type' => 'string', 'description' => 'Ville ou arrondissement'],
                'region' => ['type' => 'string', 'description' => 'Région, ex. Paris, Alsace'],
                'annee'  => ['type' => 'integer', 'description' => "Année d'usage ; favorise les écussons dont la période la contient"],
                'limite' => ['type' => 'integer', 'description' => 'Nombre de résultats (15 par défaut, 40 au plus)'],
            ]],
            'annotations' => $lecture,
        ],
        [
            'name' => 'lire_fiche',
            'title' => "Lire la fiche d'un écusson",
            'description' => "Fiche complète d'un écusson des groupes locaux : description, période, technique, couleurs, inscriptions, "
                . "groupe, ville, adresse de l'image et de la page du groupe sur le site.",
            'inputSchema' => $id,
            'annotations' => $lecture,
        ],
        [
            'name' => 'voir_image',
            'title' => "Voir l'image d'un écusson",
            'description' => "Renvoie la photo de l'écusson (600 px au plus), pour la comparer à une photo ou une description.",
            'inputSchema' => $id,
            'annotations' => $lecture,
        ],
        [
            'name' => 'lister_groupes',
            'title' => 'Lister les groupes locaux',
            'description' => "Liste des groupes locaux qui ont des écussons dans le livre, avec ville, région et identifiants des fiches.",
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                'region' => ['type' => 'string', 'description' => 'Ne garder que cette région (facultatif)'],
            ]],
            'annotations' => $lecture,
        ],
        [
            'name' => 'histoire_groupe',
            'title' => "Histoire d'un groupe local",
            'description' => "Texte du livre des groupes locaux sur un groupe (histoire, dates, responsables) et ses écussons. "
                . "Si le nom donné correspond à plusieurs groupes (une ville comme « Paris »), renvoie la liste des groupes "
                . "possibles : rappeler alors l'outil avec le nom exact.",
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['groupe'], 'properties' => [
                'groupe' => ['type' => 'string', 'description' => 'Nom du groupe ou de sa ville'],
            ]],
            'annotations' => $lecture,
        ],
    ];
}

/** Exécute un outil ; renvoie le résultat MCP (content, isError). */
function mcp_appeler(string $nom, array $args): array
{
    try {
        return match ($nom) {
            'rechercher_ecussons' => mcp_texte(mcp_rechercher($args)),
            'lire_fiche'          => mcp_lire_fiche((string) ($args['id'] ?? '')),
            'voir_image'          => mcp_voir_image((string) ($args['id'] ?? '')),
            'lister_groupes'      => mcp_texte(mcp_lister_groupes((string) ($args['region'] ?? ''))),
            'histoire_groupe'     => mcp_histoire((string) ($args['groupe'] ?? '')),
            default               => mcp_erreur_outil("Outil inconnu : $nom"),
        };
    } catch (Throwable $e) {
        error_log('livre: mcp ' . $nom . ' : ' . $e->getMessage());
        return mcp_erreur_outil('Erreur interne pendant la recherche.');
    }
}

function mcp_texte(string|array $v): array
{
    $t = is_string($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
    $r = ['content' => [['type' => 'text', 'text' => $t]], 'isError' => false];
    if (is_array($v)) { $r['structuredContent'] = $v; }
    return $r;
}

function mcp_erreur_outil(string $message): array
{
    return ['content' => [['type' => 'text', 'text' => $message]], 'isError' => true];
}

/* ---------- données ---------- */

/** Fiches des groupes locaux (déjà relues), par id. */
function mcp_fiches(): array
{
    static $f = null;
    if ($f === null) {
        $f = [];
        $st = db()->prepare('SELECT * FROM insignes WHERE livre = ? AND a_verifier = 0 ORDER BY id');
        $st->execute([MCP_LIVRE]);
        foreach ($st as $r) { $f[$r['id']] = insigne_depuis_ligne($r); }
    }
    return $f;
}

function mcp_fiche(string $id): ?array
{
    return mcp_fiches()[mcp_id($id)] ?? null;
}

/** Identifiant tel qu'en base : « g-004-01 », « G 004 01 » ou « g_004_01 » donnent « G-004-01 ». */
function mcp_id(string $id): string
{
    return strtoupper((string) preg_replace('/[\s_]+/', '-', trim($id)));
}

/** Minuscules sans accents ni ponctuation, pour comparer. */
function mcp_normal(string $s): string
{
    $s = mb_strtolower($s, 'UTF-8');
    $s = strtr($s, [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
        'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae', '’' => "'", 'ñ' => 'n',
    ]);
    return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $s));
}

/** Mots significatifs d'une recherche. */
function mcp_mots(string $s): array
{
    $mots = [];
    foreach (explode(' ', mcp_normal($s)) as $m) {
        if (strlen($m) < 2 || in_array($m, MCP_MOTS_VIDES, true)) { continue; }
        // pluriel simple : « lions » trouve « lion »
        $mots[] = strlen($m) > 3 && str_ends_with($m, 's') ? substr($m, 0, -1) : $m;
    }
    return array_values(array_unique($mots));
}

/** Années [début, fin] d'une période écrite « 1946-1969 », « vers 1950 », « années 1930 »… ou null. */
function mcp_periode(string $p): ?array
{
    if (!preg_match_all('/\b(1[89]\d\d|20\d\d)\b/', $p, $m)) { return null; }
    $a = array_map('intval', $m[1]);
    [$debut, $fin] = [min($a), max($a)];
    if ($debut === $fin) {
        if (preg_match('/ann[ée]es\s+' . $debut . '/iu', $p)) { $fin = $debut + 9; }
        else { [$debut, $fin] = [$debut - 2, $fin + 2]; }
    }
    if (preg_match('/(depuis|à nos jours|aujourd)/iu', $p)) { $fin = (int) date('Y'); }
    return [$debut, $fin];
}

function mcp_resume(array $f, ?float $score = null): array
{
    $r = ['id' => $f['id'], 'nom' => (string) $f['nom']];
    foreach (['groupe_local', 'ville', 'region', 'periode', 'forme', 'couleurs', 'motif', 'inscriptions', 'technique'] as $k) {
        $v = trim((string) ($f[$k] ?? ''));
        if ($v !== '') { $r[$k] = $v; }
    }
    $r['image'] = insigne_url($f) !== '';
    if ($score !== null) { $r['score'] = round($score, 1); }
    return $r;
}

function mcp_contient(?string $champ, string $filtre): bool
{
    $f = mcp_normal($filtre);
    return $f === '' || str_contains(mcp_normal((string) $champ), $f);
}

/* ---------- les outils ---------- */

function mcp_rechercher(array $a): array
{
    $mots = mcp_mots((string) ($a['texte'] ?? ''));
    $annee = isset($a['annee']) && is_numeric($a['annee']) ? (int) $a['annee'] : null;
    $limite = max(1, min(40, (int) ($a['limite'] ?? 15)));
    $groupe = (string) ($a['groupe'] ?? '');
    $ville = (string) ($a['ville'] ?? '');
    $region = (string) ($a['region'] ?? '');

    $trouves = [];
    foreach (mcp_fiches() as $f) {
        if ($groupe !== '' && !mcp_contient(($f['groupe_local'] ?? '') . ' ' . $f['nom'], $groupe)) { continue; }
        if ($ville !== '' && !mcp_contient($f['ville'] ?? '', $ville)) { continue; }
        if ($region !== '' && !mcp_contient($f['region'] ?? '', $region)) { continue; }

        $score = 0.0;
        $absents = 0;
        foreach ($mots as $m) {
            $vu = false;
            foreach (MCP_POIDS as $champ => $poids) {
                if (str_contains(mcp_normal((string) ($f[$champ] ?? '')), $m)) { $score += $poids; $vu = true; }
            }
            if (!$vu) { $absents++; }
        }
        if ($mots && $score === 0.0) { continue; }
        // une fiche qui contient tous les mots passe devant celles qui n'en contiennent qu'une partie
        if ($mots && $absents === 0) { $score *= 1.5; }
        if ($annee !== null) {
            $p = mcp_periode((string) ($f['periode'] ?? ''));
            if ($p && $annee >= $p[0] && $annee <= $p[1]) { $score += 3; }
            elseif ($p) { $score -= 2; }
        }
        $trouves[] = [$score, $f];
    }
    usort($trouves, fn($x, $y) => $y[0] <=> $x[0] ?: strcmp($x[1]['id'], $y[1]['id']));

    return [
        'total' => count($trouves),
        'resultats' => array_map(fn($t) => mcp_resume($t[1], $mots || $annee !== null ? $t[0] : null), array_slice($trouves, 0, $limite)),
        'remarque' => count($trouves) === 0
            ? 'Aucun écusson trouvé. Essayer moins de mots, des synonymes (brodé/tissé, écu/blason) ou sans filtre.'
            : 'Seuls les écussons du livre des groupes locaux sont consultables ici.',
    ];
}

function mcp_lire_fiche(string $id): array
{
    $f = mcp_fiche($id);
    if (!$f) { return mcp_erreur_outil("Aucun écusson des groupes locaux n'a l'identifiant « $id »."); }
    $r = ['id' => $f['id']];
    foreach (CHAMPS_INSIGNE as $k => $libelle) {
        $v = $f[$k] ?? null;
        if ($v === null || trim((string) $v) === '') { continue; }
        $r[$k] = is_numeric($v) && in_array($k, ['page_pdf', 'page_livre'], true) ? (int) $v : (string) $v;
    }
    $url = insigne_url($f);
    $r['image_url'] = $url === '' ? null : base_url() . $url;
    $pages = [];
    foreach (lieux_avec_insigne($f['id']) as $l) {
        if ($l['type'] === 'groupe') { $pages[] = ['groupe' => $l['nom'], 'url' => base_url() . '/#/groupe/' . rawurlencode($l['cle'])]; }
    }
    if ($pages) { $r['pages_du_site'] = $pages; }
    return mcp_texte($r);
}

function mcp_voir_image(string $id): array
{
    $f = mcp_fiche($id);
    if (!$f) { return mcp_erreur_outil("Aucun écusson des groupes locaux n'a l'identifiant « $id »."); }
    $fichier = insigne_fichier($f);
    if (!$fichier) { return mcp_erreur_outil("L'écusson $id n'a pas d'image."); }
    $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    $ext = strtolower(pathinfo($fichier, PATHINFO_EXTENSION));
    return ['content' => [
        ['type' => 'image', 'data' => base64_encode((string) file_get_contents($fichier)), 'mimeType' => $types[$ext] ?? 'image/jpeg'],
        ['type' => 'text', 'text' => $f['id'] . ' : ' . $f['nom']],
    ], 'isError' => false];
}

function mcp_lister_groupes(string $region): array
{
    $g = [];
    foreach (mcp_fiches() as $f) {
        $nom = trim((string) ($f['groupe_local'] ?? ''));
        if ($nom === '' || !mcp_contient($f['region'] ?? '', $region)) { continue; }
        $cle = mcp_normal($nom);
        $g[$cle] ??= ['groupe' => $nom, 'ville' => (string) ($f['ville'] ?? ''), 'region' => (string) ($f['region'] ?? ''), 'ecussons' => []];
        $g[$cle]['ecussons'][] = $f['id'];
    }
    ksort($g);
    return ['total' => count($g), 'groupes' => array_values($g)];
}

function mcp_histoire(string $groupe): array
{
    $cherche = mcp_normal($groupe);
    if ($cherche === '') { return mcp_erreur_outil('Indiquer le nom du groupe ou sa ville.'); }
    // tous les groupes dont le nom, la ville ou la clé contient la recherche ; un nom ou une clé identique l'emporte
    $candidats = [];
    $exacts = [];
    foreach (lieux_carte('groupe') as $l) {
        if (!str_contains(mcp_normal($l['nom'] . ' ' . $l['ville'] . ' ' . $l['cle']), $cherche)) { continue; }
        $candidats[] = $l;
        if (mcp_normal((string) $l['nom']) === $cherche || mcp_normal((string) $l['cle']) === $cherche) { $exacts[] = $l; }
    }
    if (!$candidats) {
        return mcp_erreur_outil("Aucun groupe ne correspond à « $groupe ». L'outil lister_groupes donne les noms exacts.");
    }
    $choix = count($exacts) === 1 ? $exacts[0] : (count($candidats) === 1 ? $candidats[0] : null);
    if ($choix === null) {
        // plusieurs groupes possibles (une ville comme « Paris ») : les lister plutôt que d'en choisir un au hasard
        return mcp_texte([
            'groupes_possibles' => count($candidats),
            'groupes' => array_map(fn($l) => [
                'groupe' => $l['nom'], 'ville' => $l['ville'],
                'page' => base_url() . '/#/groupe/' . rawurlencode($l['cle']),
            ], $candidats),
            'remarque' => "Plusieurs groupes correspondent à « $groupe ». Rappeler histoire_groupe avec le nom exact de l'un d'eux.",
        ]);
    }
    $texte = trim((string) $choix['texte']) !== '' ? (string) $choix['texte'] : texte_livre((string) $choix['pages']);
    if (mb_strlen($texte) > MCP_TEXTE_MAX) { $texte = mb_substr($texte, 0, MCP_TEXTE_MAX) . ' […]'; }
    $ids = [];
    foreach (mcp_fiches() as $f) {
        if (mcp_contient($f['groupe_local'] ?? '', $choix['nom']) && trim((string) ($f['groupe_local'] ?? '')) !== '') { $ids[] = $f['id']; }
    }
    $affiche = $choix['insigne_id'] && mcp_fiche((string) $choix['insigne_id']) ? (string) $choix['insigne_id'] : null;
    return mcp_texte([
        'groupe' => $choix['nom'], 'ville' => $choix['ville'],
        'page' => base_url() . '/#/groupe/' . rawurlencode($choix['cle']),
        'ecusson_de_la_carte' => $affiche,
        'ecussons' => $ids,
        'texte' => $texte === '' ? null : $texte,
    ]);
}

/* ---------- protocole JSON-RPC ---------- */

/** Traite un message JSON-RPC ; renvoie la réponse, ou null pour une notification. */
function mcp_message(mixed $m): ?array
{
    if (!is_array($m) || ($m['jsonrpc'] ?? null) !== '2.0' || !isset($m['method']) || !is_string($m['method'])) {
        // une réponse du client (à une requête que ce serveur n'envoie jamais) : rien à répondre
        if (is_array($m) && array_key_exists('id', $m) && (isset($m['result']) || isset($m['error']))) { return null; }
        return mcp_erreur_rpc($m['id'] ?? null, -32600, 'Requête invalide');
    }
    $notification = !array_key_exists('id', $m);
    $id = $m['id'] ?? null;
    $p = is_array($m['params'] ?? null) ? $m['params'] : [];

    $resultat = match ($m['method']) {
        'initialize' => [
            'protocolVersion' => in_array($p['protocolVersion'] ?? '', MCP_VERSIONS, true) ? $p['protocolVersion'] : MCP_VERSIONS[1],
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => [
                'name' => 'ecussons-groupes-locaux-eeif', 'title' => 'Écussons des groupes locaux EEIF',
                'version' => MCP_VERSION_SERVEUR,   // la même que « version » dans server.json, à la racine du dépôt
                'websiteUrl' => base_url() . '/',
                'icons' => [
                    ['src' => base_url() . '/mcp-icone.png', 'mimeType' => 'image/png', 'sizes' => ['256x256']],
                    ['src' => base_url() . '/mcp-icone.svg', 'mimeType' => 'image/svg+xml', 'sizes' => ['any']],
                ],
            ],
            'instructions' => "Catalogue des écussons des groupes locaux des Éclaireuses Éclaireurs Israélites de France (EEIF), "
                . "tiré du livre des groupes locaux. Pour identifier un écusson : rechercher_ecussons avec les éléments visibles "
                . "(couleurs, motif, inscriptions, forme), puis lire_fiche et voir_image sur les meilleurs candidats. "
                . "Toujours citer l'identifiant (ex. G-004-01) des fiches retenues. Le livre national n'est pas consultable ici.",
        ],
        'ping' => [],
        'tools/list' => ['tools' => mcp_outils()],
        'tools/call' => is_string($p['name'] ?? null)
            ? mcp_appeler($p['name'], is_array($p['arguments'] ?? null) ? $p['arguments'] : [])
            : null,
        'resources/list' => ['resources' => []],
        'prompts/list' => ['prompts' => []],
        default => false,
    };
    if ($notification) { return null; }
    if ($resultat === false) { return mcp_erreur_rpc($id, -32601, 'Méthode inconnue : ' . $m['method']); }
    if ($resultat === null) { return mcp_erreur_rpc($id, -32602, 'Paramètres invalides'); }
    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $resultat === [] ? new stdClass() : $resultat];   // {} et non [] en JSON
}

function mcp_erreur_rpc(mixed $id, int $code, string $message): array
{
    return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
}

/* ---------- accès ---------- */

/** Jeton attendu : en-tête « Authorization: Bearer … » ou paramètre ?cle=… (pour les connecteurs sans en-tête). */
function mcp_autorise(): bool
{
    $attendu = (string) conf('mcp', 'jeton', '');
    if ($attendu === '') { return true; }   // pas de jeton : accès libre (le livre des groupes locaux est déjà public)
    $donne = '';
    $entete = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (preg_match('/^Bearer\s+(\S+)$/i', $entete, $m)) { $donne = $m[1]; }
    elseif (isset($_GET['cle']) && is_string($_GET['cle'])) { $donne = $_GET['cle']; }
    return $donne !== '' && hash_equals($attendu, $donne);
}

/** Anti-abus : au plus N requêtes par minute et par adresse IP (fichiers dans storage/mcp-limite). */
function mcp_limite_atteinte(): bool
{
    $max = (int) conf('mcp', 'requetes_par_minute', 60);
    if ($max <= 0) { return false; }
    $d = stockage('mcp-limite');
    if (!is_dir($d)) { @mkdir($d, 0770, true); }
    $minute = date('YmdHi');
    $f = $d . '/' . substr(ip_hash(), 0, 32);
    $h = @fopen($f, 'c+');
    if (!$h) { return false; }
    flock($h, LOCK_EX);
    [$m, $n] = array_pad(explode(' ', (string) stream_get_contents($h)), 2, '0');
    $n = $m === $minute ? (int) $n + 1 : 1;
    ftruncate($h, 0);
    rewind($h);
    fwrite($h, "$minute $n");
    flock($h, LOCK_UN);
    fclose($h);
    // ménage de temps en temps : fichiers de plus d'une heure
    if (random_int(1, 200) === 1) {
        foreach (glob($d . '/*') ?: [] as $vieux) { if (filemtime($vieux) < time() - 3600) { @unlink($vieux); } }
    }
    return $n > $max;
}
