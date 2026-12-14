# Serveur MCP des écussons des groupes locaux EEIF

[![mcptry](https://mcptry.com/badge/io.github.alexsebbane/ecussons-groupes-locaux-eeif)](https://mcptry.com/servers/io.github.alexsebbane/ecussons-groupes-locaux-eeif)

Serveur [MCP](https://modelcontextprotocol.io) (Model Context Protocol), en lecture seule, qui permet à Claude ou à tout autre assistant IA compatible de chercher dans les **écussons des groupes locaux** des Éclaireuses Éclaireurs Israélites de France (EEIF), tirés du livre des groupes locaux publié sur [lelivredesinsigneseeif.sebbane.org](https://lelivredesinsigneseeif.sebbane.org/).

- **Adresse** : `https://lelivredesinsigneseeif.sebbane.org/mcp.php`
- **Transport** : Streamable HTTP, sans session (chaque requête POST reçoit sa réponse en JSON). CORS ouvert, requêtes OPTIONS acceptées : utilisable depuis un client web.
- **Accès** : libre, limité à 60 requêtes par minute et par adresse IP.
- **Registre officiel MCP** : `io.github.alexsebbane/ecussons-groupes-locaux-eeif`

## Outils

| Outil | Rôle |
|---|---|
| `rechercher_ecussons` | Recherche par mots-clés (couleurs, motif, inscription, forme…) avec filtres groupe, ville, région, année |
| `lire_fiche` | Fiche complète d'un écusson (identifiant comme `G-004-01`, majuscules ou minuscules) |
| `voir_image` | Photo de l'écusson, pour la comparer à une photo |
| `lister_groupes` | Groupes locaux présents dans le livre, avec leurs écussons |
| `histoire_groupe` | Texte du livre sur un groupe ; si le nom correspond à plusieurs groupes (« Paris »), la liste des groupes possibles |

Seuls les écussons du livre des groupes locaux sont consultables. Le livre national et les fiches pas encore relues ne sortent jamais par ce serveur.

## Brancher un client

- **Claude Code** :
  ```
  claude mcp add --transport http ecussons-gl https://lelivredesinsigneseeif.sebbane.org/mcp.php
  ```
- **Application Claude ou claude.ai** : Paramètres > Connecteurs > Ajouter un connecteur personnalisé, avec l'adresse ci-dessus.
- **Explorer les outils** (l'équivalent de Swagger UI) : `npx @modelcontextprotocol/inspector`, transport « Streamable HTTP ».

## Contenu du dépôt

Ce dépôt est une **copie en lecture** du code du serveur MCP, extraite du dépôt (privé) du site, qui reste la référence. Il sert à consulter le code et à décrire le serveur pour le registre MCP.

| Fichier | Rôle |
|---|---|
| `server.json` | Description du serveur au format du registre officiel MCP |
| `LICENSE` | Licence MIT du code |
| `serveur/public/mcp.php` | Point d'entrée HTTP : méthodes, CORS, jeton, limite de requêtes |
| `serveur/app/mcp.php` | Outils et protocole JSON-RPC |
| `serveur/public/mcp-icone.png` | Icône du serveur : l'écusson M6-013-02 (« éclaireuses éclaireurs israélites de france »), 256 px |
| `outils/deploy/apache-mcp.conf` | Configuration Apache (transmission de l'en-tête `Authorization` à PHP-FPM) |

Le code s'appuie sur des fonctions du site qui ne sont pas dans ce dépôt : accès à la base SQLite des fiches (`db()`, `insigne_depuis_ligne()`, `insigne_url()`, `insigne_fichier()`), pages des groupes (`lieux_carte()`, `lieux_avec_insigne()`, `texte_livre()`) et réglages (`conf()`, `base_url()`, `stockage()`, `ip_hash()`). PHP 8.2 ou plus, sans autre dépendance.

## Licence

Le code est sous licence MIT (voir `LICENSE`). L'icône reproduit un écusson des EEIF : elle n'est pas couverte par cette licence.
