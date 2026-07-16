# Bereitstellung & Deployment-Anleitung (Deployment Guide)

Dieses Dokument beschreibt die Bereitstellung des Projektmanagement-Tools auf einem lokalen **LAMP-Stack-Server** oder über **Coolify** (Docker-basiert).

Da das Tool auf einer schlanken **Flat-File-Datenbank** (Markdown-Dateien und JSON-Dateien im Ordner `data/`) basiert, ist **keine relationale Datenbank (wie MySQL/MariaDB) erforderlich**. Dies vereinfacht das Deployment erheblich.

---

## ⚡ Vorbereitende Code-Änderungen (Bereits durchgeführt)

1. **Dynamische API-URL (`API_BASE`):**
   In [App.vue](file:///home/luis/projektmanagement/frontend/src/App.vue) wurde die API-URL dynamisch konfiguriert:
   ```javascript
   const API_BASE = import.meta.env.VITE_API_BASE || (import.meta.env.DEV ? 'http://localhost:8000/api.php' : '/backend/api.php')
   ```
   * **Im Entwicklungsmodus (`npm run dev`):** Das Frontend nutzt standardmäßig den lokalen PHP-Server unter `http://localhost:8000/api.php`.
   * **In Produktion (Build):** Es wird standardmäßig der relative Pfad `/backend/api.php` genutzt. Das Frontend und das Backend können somit auf demselben Port/Server unter einer gemeinsamen Domain betrieben werden.
   * **Custom API URL:** Über die Umgebungsvariable `VITE_API_BASE` kann bei Bedarf eine abweichende API-Adresse definiert werden.

2. **Dynamische cURL-Snippets:**
   Im [QuickImportModal.vue](file:///home/luis/projektmanagement/frontend/src/components/QuickImportModal.vue) werden die cURL-Snippets für API-Import und Backup-Exporte nun dynamisch auf Basis der Host-Domain (via `window.location.origin`) generiert, wenn ein relativer Pfad verwendet wird.

---

## 📂 Option A: Lokaler LAMP-Stack-Server (Manuelle Bereitstellung)

Diese Option eignet sich, wenn das Tool auf einem traditionellen Webserver (z. B. Apache, PHP 8.2 oder 8.4) bereitgestellt werden soll.

### 1. Systemvoraussetzungen
* **Webserver:** Apache (empfohlen) oder Nginx.
* **PHP:** Version 8.2 oder höher (PHP 8.4 empfohlen).
* **PHP-Erweiterungen:** `php-zip` (zwingend erforderlich für die Backup-Exportfunktion im Admin-Bereich).

### 2. Build des Frontends
Führe auf Deinem lokalen Rechner im Verzeichnis `frontend` folgenden Befehl aus:
```bash
npm run build
```
Vite generiert die statischen HTML-, CSS- und JS-Dateien im Ordner `frontend/dist`.

### 3. Struktur auf dem Webserver
Kopiere die Dateien so auf Deinen Server (z. B. nach `/var/www/html/` oder ein Unterverzeichnis), dass folgende Ordnerstruktur entsteht:

```
[Webspace-Root]/ (z.B. /var/www/html/)
├── index.html            # Aus frontend/dist/
├── assets/               # Aus frontend/dist/assets/
├── favicon.png
├── favicon.svg
├── backend/
│   └── api.php          # Aus backend/api.php
└── data/                 # Das gesamte Datenverzeichnis aus data/
    ├── tasks/
    ├── users.json
    ├── teams.json
    └── .htaccess         # Schutzdatei
```

### 4. Schreibrechte setzen
Damit die PHP-API Aufgaben und Benutzer speichern kann, muss der Webserver-Nutzer (z. B. `www-data` unter Debian/Ubuntu) Schreibrechte auf den `data/`-Ordner besitzen:
```bash
chown -R www-data:www-data /var/www/html/data
chmod -R 775 /var/www/html/data
```

### 5. Datensicherheit (WICHTIG)
Da die Daten in Flachdateien unter `data/` liegen, dürfen diese **nicht öffentlich über den Browser herunterladbar** sein. 

* **Für Apache:** Es wurde bereits eine Datei `data/.htaccess` erstellt mit:
  ```apache
  Require all denied
  ```
  Stelle sicher, dass in Deiner Apache-Konfiguration `AllowOverride All` für Dein Verzeichnis aktiv ist, damit die `.htaccess`-Regel greift.
* **Für Nginx:** Füge folgenden Block zu Deiner Serverkonfiguration hinzu, um den Direktzugriff zu blockieren:
  ```nginx
  location /data {
      deny all;
  }
  ```

---

## 🐳 Option B: Coolify Deployment (Docker-basiert)

Coolify eignet sich hervorragend für ein vollautomatisches, containerisiertes Deployment. Im Hauptverzeichnis des Projekts wurde bereits ein [Dockerfile](file:///home/luis/projektmanagement/Dockerfile) erstellt.

### 1. Funktionsweise des Dockerfiles
Das Dockerfile verwendet ein **Multi-Stage-Build**:
1. **Stage 1 (Vite Build):** Baut das Frontend über Node.js 20-alpine und erzeugt das Produktions-Build.
2. **Stage 2 (Production Server):** Basiert auf `php:8.4-apache`. Es installiert die benötigten Bibliotheken für die Zip-Erstellung, kopiert die gebauten Frontend-Dateien und das PHP-Backend und sperrt den direkten Webzugriff auf das `/var/www/html/data`-Verzeichnis direkt in der Apache-Konfiguration.

### 2. Einrichtung in Coolify
1. **Projekt anlegen:** Erstelle in Deinem Coolify-Dashboard ein neues Projekt.
2. **Ressource hinzufügen:** Wähle **"Application"** und verknüpfe Dein Git-Repository.
3. **Build Pack auswählen:** Wähle als Build Pack **"Dockerfile"** aus. Coolify erkennt das [Dockerfile](file:///home/luis/projektmanagement/Dockerfile) im Root-Verzeichnis automatisch.
4. **Persistenten Speicher (Volume) einrichten:**
   * **Sehr wichtig:** Da alle Projektdaten in Dateien gespeichert werden, gehen diese bei jedem Container-Neustart verloren, wenn sie nicht auf einem persistenten Speicher liegen.
   * Gehe in Coolify in den Tab **"Storages"** (Speicher) der Anwendung.
   * Füge ein neues Volume hinzu:
     * **Destination path (Zielpfad im Container):** `/var/www/html/data`
     * **Volume Name:** z. B. `pm-tool-data`
5. **Domain konfigurieren:** Trage Deine gewünschte Domain (z. B. `https://pm.deine-domain.de`) ein. Coolify kümmert sich automatisch um das SSL-Zertifikat (Let's Encrypt) und den Reverse-Proxy.
6. **Deploy:** Klicke auf **"Deploy"** im Coolify Dashboard. Die Anwendung wird gebaut, der Container gestartet, und die App ist sofort online.

---

## 🤖 MCP-Server in Produktion (Optional)

Der Model Context Protocol (MCP) Server unter `/mcp-server` dient dazu, Aufgaben und Daten lokal für LLM-Clients bereitzustellen.
* In den meisten Produktions-Szenarien läuft der MCP-Server lokal auf dem Client-Rechner des Entwicklers (z.B. Claude Desktop, Cursor) und greift über SSH oder einen Port auf die Daten zu.
* Alternativ kann der MCP-Server auf dem Host-Server per PM2 oder als eigener Docker-Container gestartet werden. Eine Dokumentation der IMAP-Anbindung findest Du in der [README.md](file:///home/luis/projektmanagement/README.md).
