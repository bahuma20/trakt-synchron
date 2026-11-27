# Trakt Synchronsprecher Suche

Privates Browsertool für **bahuma20**: Film oder Serienfolge in Trakt auswählen, einen Schauspieler anklicken und die deutsche Stimme sowie bekannte Sprechrollen aus der eigenen Trakt-Historie entdecken.

_(some vibe coded shit)_

## Lokal starten (WSL + Lando)

```bash
cd /home/max/development/trakt-synchron
cp .env.example .env # nur bei der ersten Einrichtung; vorhandene .env behalten
lando start
lando composer install
lando php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
# Ausgabe als APP_SECRET in .env eintragen
lando console app:setup
```

Die lokale `.env` wurde bei der Ersteinrichtung bereits mit einem zufälligen Secret angelegt. Sie wird nicht eingecheckt. Standarddatenbank: MariaDB 10.11 in Lando (`symfony` / `symfony`). PHP und Composer ausschließlich über Lando ausführen; die Host-PHP-Version ist unerheblich.

Die Anwendung läuft unter `https://trakt-synchron.lndo.site`. Falls die lokale DNS-Auflösung diese Domain nicht auflöst: `127.0.0.1 trakt-synchron.lndo.site` in die lokale Hosts-Datei aufnehmen. Die von `lando info` ausgegebenen localhost-Ports sind ebenfalls für die Vorschau nutzbar. Die Login-Callback-URL muss zur tatsächlich verwendeten Adresse passen. Für HTTPS muss das lokale Lando-Zertifikat im Browser vertrauenswürdig sein.

Das Landofile verwendet explizite PHP-/Apache- und MariaDB-Services. Damit wird der veraltete Symfony-CLI-Installationsschritt des vorhandenen Symfony-Rezepts vermieden. Composer wird mit verifiziertem Installer eingerichtet; die Symfony-CLI ist nicht erforderlich. Die Datenbankzugänge entsprechen deiner Symfony-Vorlage. Bei einer bereits vorhandenen Umgebung nach dieser Änderung einmal `lando rebuild -y` ausführen.

## Trakt-App einrichten

1. Unter <https://app.trakt.tv/oauth/applications> eine persönliche Development-App anlegen.
2. Die exakte Callback-URL registrieren, lokal standardmäßig `https://trakt-synchron.lndo.site/auth/trakt/check`; produktiv die eigene HTTPS-Domain verwenden.
3. `TRAKT_CLIENT_ID` und `TRAKT_REDIRECT_URI` in `.env` eintragen. Ein Client Secret wird bei PKCE weder benötigt noch mitgeschickt.
4. Mit `bahuma20` anmelden. Die Anwendung prüft `/users/settings`, speichert die Account-UUID und lässt andere Accounts nicht zu.
5. Optional `TRAKT_ALLOWED_UUID` bereits vor dem ersten Login setzen. Sonst wird die UUID beim ersten erfolgreichen Login für `bahuma20` fest gebunden.

Die Anmeldung verwendet **Symfony Security + KnpU OAuth2 Client Bundle + League OAuth2 Client**, Authorization Code mit PKCE/S256 und State-Prüfung. Trakt stellt hierfür OAuth 2.0 bereit, kein OIDC. Der feste `TRAKT_REDIRECT_URI` wird bei Autorisierung und Token-Austausch unverändert verwendet.

Tokens werden verschlüsselt in der Datenbank gespeichert. `APP_SECRET` darf nach Einrichtung nicht beliebig geändert werden; sonst ist eine erneute Trakt-Anmeldung erforderlich. Refresh-Tokens werden unter einem gemeinsamen Symfony-Lock erneuert und atomar ersetzt. „Abmelden“ beendet die lokale Sitzung; die gespeicherte Trakt-Verbindung bleibt für den nächsten Login erhalten. Die Freigabe kann auch in den Trakt-App-Einstellungen widerrufen werden.

## Verwendung und Zuordnungen

- Suche nach einem Film oder einer Serie. Bei Serien Staffel und Folge auswählen; Specials sind Staffel 0.
- Die Besetzung stammt aus der offiziellen Trakt-API; Gastdarsteller werden zusammengeführt.
- Nach Klick auf einen Schauspieler wird das Werk über externe IDs und Wikidata mit der Deutschen Synchronkartei verbunden.
- Fehlt eine eindeutige Zuordnung, einen Suchvorschlag bestätigen oder die passende Synchronkartei-URL eingeben. Bestätigte Zuordnungen bleiben gespeichert und können geändert werden.
- Wikidata wird über die offizielle Action-API mit exakten Property-Suchen abgefragt. Die Anwendung benötigt den zeitweise gestörten SPARQL-Dienst nicht.
- Alternativen werden mit der nativen `haswbstatement:P…=…|P…=…`-Syntax verknüpft. Ein textuelles `OR` zwischen mehreren Filtern liefert dort keine verlässliche ODER-Suche. Cache-Version 3 verwirft frühere fehlerhafte Negativzuordnungen automatisch.
- Namen mit abweichender Schreibweise können aus der Synchronbesetzung manuell ausgewählt werden.
- Sprecherwechsel und Synchronfassungen bleiben getrennte Besetzungsangaben. Die originale Besetzungsnotiz ist in den Ergebnisdetails sichtbar.
- Der Abgleich läuft in kleinen Batches im Browser. Fehler lassen sich am letzten erfolgreichen Batch erneut versuchen; bereits gefundene Treffer bleiben sichtbar.
- Wikidata-Zuordnungen werden für bis zu **100 unterschiedliche Filme und Serien gemeinsam** gesucht; Entity-Details werden in zulässigen 50er-Paketen geladen. Doppelte Werke werden nur einmal gesucht. Jede positive Zuordnung wird 30 Tage, jeder fehlende/mehrdeutige Treffer 7 Tage unabhängig von Sprecher und Seitenaufteilung gecacht.
- Ein globaler Anfrageabstand begrenzt Wikidata-Zugriffe auch bei mehreren offenen Tabs. Bei HTTP 429/503 oder `maxlag` wird `Retry-After` beachtet (ohne Vorgabe 60 Sekunden). Der Browser zeigt einen Countdown und setzt denselben Batch automatisch fort. Erfolgreiche Zwischenschritte bleiben gecacht und werden nicht erneut angefordert.
- „Aus deiner Historie“ zeigt Filme beziehungsweise belegte Folgenüberschneidungen. Reine Serienüberschneidungen werden separat gekennzeichnet.
- Karten ohne Historientreffer enthalten **„Auf Trakt öffnen“**, um fehlende Filme oder Serien dort selbst nachzutragen. Bei bekannter Trakt-ID führt der Link direkt zum Werk; externe IDs werden erst beim Klick eindeutig aufgelöst. Die Anwendung verändert dabei keine Sichtungen.
- Beim Synchronisieren werden alle Trakt-Seiten anhand der Pagination-Header geladen, auch wenn Trakt die angeforderte Seitengröße begrenzt. Ältere, potenziell unvollständige Snapshots werden automatisch einmal vollständig ersetzt.
- Ohne eindeutige ID-Zuordnung wird eine Rolle als **nicht zugeordnet** markiert, nicht als ungesehen. Wikidata ist nicht vollständig.
- Bei unzugeordneten Rollen öffnet **„Wikidata-Zuordnung ergänzen“** eine Hilfeseite mit Suchvorschlägen, direkter Wikidata-Suche, kopierbarer Synchronkartei-ID und passender Eigenschaft (`P3844` für Filme, `P4834` für Serien). Nach Auswahl eines Q-Eintrags lässt sich eine QuickStatements-Anweisung einschließlich Quellenlink vorbereiten. Der Link hat keine automatische Ausführung; Prüfung und Veröffentlichung erfolgen durch dich auf QuickStatements/Wikidata. Die Anwendung schreibt keine Daten dorthin.
- **„Zuordnung neu prüfen“** aktualisiert nach deinem Beitrag gezielt die Zuordnung dieses Werks. Negative Cache-Einträge und zugehörige Einzelabfragen werden dafür erneuert; die normale Anfragedrosselung bleibt aktiv. Die Wikidata-Suche kann Änderungen erst nach einer Verzögerung finden.
- Die Historie belegt eine Sichtung, keine bestimmte gehörte Sprache oder Synchronfassung. Abweichende Episodenreihenfolgen zwischen Quellen können eine manuelle Prüfung erfordern.

Es gibt keinen Gesamtdatenbank-Crawl. Die feste Synchrondatenquelle ist die Deutsche Synchronkartei; ihre HTML-Detailseiten und die interne Suchvorschlagsfunktion werden bedarfsgesteuert abgerufen. Das Website-Format kann sich ändern. Die Einschränkungen der Quelle sind bekannt; die Implementierung folgt der ausdrücklich gewünschten privaten Nutzung. Quellenlinks bleiben sichtbar.

## Speicher und Bilder

**Bilder werden nicht auf der Serverfestplatte gespeichert.** Ein authentifizierter, signierter Bildproxy lädt ausschließlich Bilder von erlaubten Trakt-CDN-Hosts, ohne Weiterleitungen und mit maximal 5 MiB. Der HTTP-Client verwendet kein Datei-Buffering. Übertragungsdaten liegen kurz im RAM; Cache-Header erlauben dem Browser eine lokale Speicherung für 24 Stunden. Fehler führen zum lokalen Platzhalter.

Dieser Proxy ist kein serverseitiger Bildercache. Ob Trakt einen ausschließlich browserseitigen Cache als ausreichend akzeptiert, ist nicht zugesichert. CDN-Sperren können zu Platzhaltern führen.

Die Ergebniskarten zeigen Schauspielerporträts neben Name und Rolle. Die Trakt-Personensuche wird erst beim sichtbaren Bild aufgerufen, mit exaktem Namensabgleich; mehrdeutige Namen erhalten einen Platzhalter. Wiederkehrende Schauspieler teilen dieselbe Bildzuordnung (30 Tage), fehlende Bilder werden einen Tag gecacht. Auch diese Bilder laufen ausschließlich durch den Bildproxy und Browsercache.

Zusätzlich zeigen Historientreffer und weitere Sprechrollen das Film-/Serienposter. Dazu werden ausschließlich bereits bekannte Trakt-/IMDb-/TMDB-IDs verwendet, keine neue Titelzuordnung. Beim Rendern werden nur bestehende Mapping-Caches gelesen; ohne eindeutige Zuordnung erscheint ein Poster-Platzhalter. Nach dem Historienabgleich werden neu verfügbare Poster ergänzt. Poster werden wie Schauspielerfotos verzögert über den signierten Proxy geladen und nicht als Bilddatei gespeichert.

Gespeichert werden ausschließlich Tokens, Sichtungsdaten, Zuordnungen und Metadaten. Metadatencaches sind zeitlich begrenzt: Suche 1 Stunde, Trakt-Details typischerweise 1 Tag, Synchronbesetzungen 7 Tage, Wikidata-Abfragen 30 Tage. Abgelaufene Dateien regelmäßig entfernen:

```bash
lando console cache:pool:prune
```

Produktiv als täglicher Cronjob, mit dem richtigen PHP 8.4 und Anwendungspfad:

```cron
20 4 * * * cd /pfad/stimmspur && APP_ENV=prod APP_DEBUG=0 php bin/console cache:pool:prune --no-interaction
```

## Tests und Prüfungen

```bash
lando test
lando console lint:container
lando console lint:yaml config
lando console lint:twig templates
lando composer validate --strict
lando composer audit
```

Tests verwenden SQLite im Speicher sowie simulierte Trakt-/Synchronkartei-Antworten und benötigen keine Secrets. Sie prüfen Account- und UUID-Bindung, PKCE inklusive Token-Austausch, private Routen, Bildproxy-Ziele, Parser, Filmnavigation und folgengenauen Historienabgleich.

Optionale manuelle Parserprüfung an wenigen echten Seiten (WSL Python 3, kein Batch-Crawl):

```bash
python3 tools/inspect-source.py
lando php tools/check-samples.php
lando php tools/check-mapping.php
```

Diese lokalen HTML-Beispiele landen ausschließlich im ignorierten `var/samples/`. Sie sind kein Bestandteil des Deployments.


## Deployment über GitHub Actions

Der Workflow `.github/workflows/deploy.yml` installiert bei Push auf `main` oder manueller Ausführung auf `main` die Produktionsabhängigkeiten mit Composer und kopiert die Dateien per **rsync über SSH direkt in `DEPLOY_ROOT`**. Danach werden die Kommandos aus `deploy/post-deploy.sh` per SSH ausgeführt. Es gibt einen Deployment-Job, keine Release-Verzeichnisse, Artefakte oder vorgeschalteten Testjobs.

### Server einmalig vorbereiten

Benötigt: PHP 8.4 für CLI und Web, MariaDB/MySQL, Bash, SSH und rsync. PHP-Erweiterungen: ctype, iconv, intl, mbstring, PDO-MySQL, sodium, DOM/XML; cURL empfohlen. Webroot ist ausschließlich `DEPLOY_ROOT/public/`.

Die aktuellen Composer-Abhängigkeiten benötigen mindestens **PHP 8.4.1**. Die PHP-Version der Website und das per SSH aufgerufene CLI-PHP können unterschiedlich sein. Die Post-Deployment-Kommandos verwenden standardmäßig `php8.4`. Falls das Programm auf deinem Server anders heißt, im GitHub-Environment `production` die **Variable** `DEPLOY_PHP` setzen, beispielsweise auf `/usr/bin/php8.4` oder den tatsächlichen Hosting-Pfad. Mit `command -v php8.4` und anschließend `<pfad> -v` lässt sich das per SSH prüfen. Der gewählte Interpreter wird vor dem ersten Symfony-Kommando geprüft und für alle folgenden Kommandos verwendet.

```text
/pfad/stimmspur/
  .env               # ausschließlich auf dem Server, APP_ENV=prod, APP_DEBUG=0
  public/
  src/
  vendor/
  var/               # bleibt beim Upload erhalten
```

1. Eine Datenbank und einen eingeschränkten Datenbankbenutzer anlegen.
2. `.env` direkt im Zielverzeichnis aus `.env.example` erstellen: produktiven zufälligen `APP_SECRET`, Datenbankzugang, Trakt-App-Konfiguration, `APP_ENV=prod`, `APP_DEBUG=0` setzen.
3. Deployment- und Webprozess müssen `.env` lesen und `var/` schreiben können. Bei unterschiedlichen Benutzern gemeinsame Gruppe/ACL konfigurieren.
4. Apache mit `mod_rewrite` und `AllowOverride` betreiben oder unter Nginx `try_files $uri /index.php$is_args$args` sowie PHP-FPM passend konfigurieren.
5. PHP-OPcache muss Dateizeitstempel prüfen oder beim Deploy vom Hosting kontrolliert erneuert werden.

### GitHub-Secrets im Environment `production`

| Secret | Inhalt |
| --- | --- |
| `DEPLOY_HOST` | SSH-Hostname |
| `DEPLOY_PORT` | Port, leer = 22 |
| `DEPLOY_USER` | Deployment-Benutzer |
| `DEPLOY_ROOT` | Absoluter Zielpfad; Buchstaben, Zahlen, `.`, `_`, `-`, `/` |
| `DEPLOY_SSH_KEY` | Privater SSH-Key mit passendem Serverzugriff |
| `DEPLOY_KNOWN_HOSTS` | Vorab verifizierter Host-Key im OpenSSH-known_hosts-Format, bei anderem Port mit `[host]:port` |

Anwendungssecrets bleiben auf dem Server in `.env`. Der SSH-Host-Key wird anhand von `DEPLOY_KNOWN_HOSTS` geprüft.

`deploy/rsync-excludes.txt` schließt insbesondere `.env*`, `var/`, `data/`, Upload-Verzeichnisse, Git-Dateien, lokale Tools und Tests aus. Eigene Datenverzeichnisse dort ergänzen. Der Upload kopiert und aktualisiert Dateien ohne zusätzliche Serverdateien zu löschen.

In `deploy/post-deploy.sh` stehen die anschließenden Kommandos:

```bash
"$php_bin" bin/console app:setup --no-interaction
"$php_bin" bin/console cache:clear --no-warmup --env=prod --no-debug --no-interaction
"$php_bin" bin/console cache:warmup --env=prod --no-debug --no-interaction
"$php_bin" bin/console cache:pool:prune --no-interaction
```

## Stand der Verifikation

Weitere Post-Deployment-Kommandos können direkt in diesem Skript ergänzt werden.

Lokal in Lando geprüft: PHPUnit, Container/YAML/Twig, Composer, echte Synchronkartei-Beispielseiten, persönliche Trakt-Historie sowie Bild- und Posterabrufe. Der reale GitHub-/Server-Deploy benötigt noch die Serverkonfiguration; er wurde nicht ausgelöst.
