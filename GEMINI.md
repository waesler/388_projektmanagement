# Projekt-Dokumentation & Übergabe-Protokoll

Dieses Dokument dient als zentrale Übersicht über den aktuellen Entwicklungsstand des Projektmanagement-Tools, damit die Arbeit jederzeit nahtlos fortgesetzt werden kann.

---

## 📅 Letzter Stand: 23. Juni 2026

### 🚀 Hauptmerkmale & Architektur
Das Tool ist für kleinere Unternehmen optimiert und nutzt eine schlanke, dateibasierte Architektur (**Flat-File-Datenbank**):
1. **Frontend:** Vue 3 (Composition API / `<script setup>`) mit Tailwind CSS v4.
2. **Backend:** Eine performante PHP-API ([api.php](file:///home/luis/projektmanagement/backend/api.php)), die alle Daten in strukturierten JSON- und Markdown-Dateien unter `data/` ablegt.
3. **MCP-Server:** Ermöglicht die Anbindung externer Agenten (z. B. automatisches Anlegen von Aufgaben über eingehende E-Mails).
4. **Mehrsprachigkeit:** Die gesamte Oberfläche ist auf **Deutsch** lokalisiert (einschließlich deutsche Datums- und Zeitformate).
5. **Farbkonzept:** Angelehnt an ein edles, dunkles Farbthema mit ansprechenden HSL-Farbtönen und responsivem Darkmode.
6. **Projektportal:** Die Markenbezeichnung "Antigravity Portal" wurde vollständig durch "Projektportal" ersetzt.

---

## 🛠️ Implementierte Features

### 1. Datenmodell & Speicherung
* **Ordnerstrukturen (Kunden/Projekte):** 
  * Hauptordner auf der ersten Ebene werden im Format `[Kundennummer]_[Projektname]` angelegt (z. B. `100001_Posteingang`, Kundennummer max. 6-stellig).
  * Unterordner / Subprojekte werden ohne Kundennummer, rein über den `[Projektname]` angelegt (z. B. `100001_Posteingang/Unterordner`).
* **Aufgaben:** Jede Aufgabe wird als `.md`-Datei mit YAML-Frontmatter gespeichert.
* **Kommentare:** 
  * **Projekt-Kommentare** werden in `_comments.json` innerhalb des Projektordners abgelegt.
  * **Task-Kommentare** werden in `_task_comments.json` innerhalb des Projektordners, referenziert über die Task-ID, abgelegt.

### 2. Benutzer- & Teamverwaltung (RBAC) & Analytics
* **Rollen:** Unterstützung für `admin` (Vollzugriff, Benutzerverwaltung), `user` (Erstellen/Bearbeiten) und `viewer` (nur Leserechte).
* **Teams:** Benutzer können in Teams gruppiert werden. Zuweisungen von Aufgaben sind an einzelne Benutzer oder an Teams möglich.
* **Today-Ansicht & Zeiterfassung:**
  * Tagesübersicht mit Sortier- (Fälligkeit, Priorität, Projekt) und Gruppierungsoptionen (Projekt, Status) sowie einem Filter für erledigte Aufgaben.
  * Zeiterfassungspanel zeigt an, wie viele Stunden der Benutzer heute gearbeitet hat (berechnet anhand manuell erfasster und per Live-Timer gestoppter Zeiteinträge).
  * Ein interaktives SVG-Säulendiagramm stellt die Arbeitszeit der letzten 7 Tage mit Hover-Tooltips übersichtlich dar.

### 3. Workspace-Ansichten & Unteraufgaben-Expander
* **Kanban-Board:** Visualisierung der Aufgaben in Spalten (Zu Tun, In Bearbeitung, Erledigt). Jede Kanban-Spaltenkarte verfügt über einen Chevron-Button, mit dem die Unteraufgaben (Level-1 und Level-2) inline ein- und ausgeblendet werden können.
* **Tabelle / Listenansicht:** Tabellarische Ansicht aller Tasks mit Spaltensortierung. Der Titel-Spalte wurde ein Chevron-Button hinzugefügt, um die Unteraufgaben direkt als verschachtelte Detailzeile unter dem Task anzuzeigen.
* **Gantt-Diagramm:** Interaktiver Zeitstrahl (25-tägiges Fenster). Auch hier können Unteraufgaben über einen Chevron-Button direkt in der linken Spalte aufgeklappt werden (das Layout wächst dynamisch mit).

### 4. Kommentar- & Benachrichtigungssystem mit Direktnavigation
* **User-Tagging & Kommentarverlauf:** Tagging über `@Benutzername` in Kommentaren (Projekt- und Task-Ebene).
* **Zuweisungs- & Erwähnungs-Benachrichtigungen:**
  * Benachrichtigungen bei Zuweisung einer Aufgabe oder @Erwähnung im Kommentar.
  * Die Benachrichtigungen werden im Header (Glocken-Symbol) mit einem roten Badge angezeigt.
  * **Direktnavigation:** Bei Aufgaben-Zuweisungen und Task-Kommentaren enthält die Benachrichtigung einen Link (`👉 Zur Aufgabe wechseln`), der den Benutzer direkt zum Workspace navigiert, das Projekt öffnet und das Bearbeitungsmodal der Aufgabe startet.

---

## 📂 Code-Struktur (Refactoring)
Das monolithische Frontend wurde in wiederverwendbare, schlanke Vue-Komponenten aufgeteilt (`frontend/src/components/`):
* [Header.vue](file:///home/luis/projektmanagement/frontend/src/components/Header.vue): Navigation, Profilumschalter, Darkmode-Toggle und Benachrichtigungen (mit Link-Direktnavigation).
* [Dashboard.vue](file:///home/luis/projektmanagement/frontend/src/components/Dashboard.vue): Workspace-Statistiken, Projektfortschritt und Aufgaben mit hoher Priorität.
* [TodayView.vue](file:///home/luis/projektmanagement/frontend/src/components/TodayView.vue): Eigene Aufgaben des Nutzers, Arbeitszeit-Berechnung und SVG-Diagramm.
* [WorkspaceView.vue](file:///home/luis/projektmanagement/frontend/src/components/WorkspaceView.vue): Projektordner-Navigation, Kanban/Tabelle/Gantt (jeweils mit Unteraufgaben-Expander) und Projekt-Kommentarspalte.
* [AdminView.vue](file:///home/luis/projektmanagement/frontend/src/components/AdminView.vue): Verwaltung von Benutzern und Teams.
* [TaskModal.vue](file:///home/luis/projektmanagement/frontend/src/components/TaskModal.vue): Kompaktes Modal (Breite: `max-w-4xl`) zur Bearbeitung von Aufgaben, Subtasks-Editor (2 Ebenen) und Task-Kommentaren.
* [ProjectModal.vue](file:///home/luis/projektmanagement/frontend/src/components/ProjectModal.vue) / [UserModal.vue](file:///home/luis/projektmanagement/frontend/src/components/UserModal.vue) / [TeamModal.vue](file:///home/luis/projektmanagement/frontend/src/components/TeamModal.vue): Dialogfenster zum Anlegen und Bearbeiten (Kundennummer ist im `ProjectModal` optional, wenn ein Elternordner selektiert ist).

---

## ⚡ Aktueller Status & Ausführung
* **Start-Skript:** `./run.sh` startet im Hintergrund den PHP-API-Server (Port `8000`) und den Vite-Dev-Server (Port `5173`).
* **Vite-Build:** Läuft stabil und kompiliert das CSS/JS fehlerfrei (`npm run build`).

---

## 📌 Abgeschlossene Aufgaben & Erweiterungen

### 1. Rechteprüfung im Backend (RBAC Enforce)
* **Zentraler Backend-Schutz:** In [api.php](file:///home/luis/projektmanagement/backend/api.php) wird die Rolle des anfragenden Nutzers (`X-User-Id` Header) geprüft.
* **Viewer-Schutz:** `viewer` (Betrachter) haben keinerlei Schreibrechte im Backend (gilt für Aufgaben, Projekte, Kommentare, Benutzer und Teams) und erhalten HTTP 403.
* **Admin-Schutz:** Administrative Endpunkte (`save_user`, `save_team` etc.) sind streng auf die Rolle `admin` beschränkt.
* **Frontend-Integration:** Die Header `X-User-Id` werden bei allen POST/DELETE-Anfragen im Frontend mitgeschickt.

### 2. Erweiterte Layouts für die Persönliche Tagesübersicht (Tabelle, Gantt)
* **Layout-Umschalter:** In der Tagesübersich ([TodayView.vue](file:///home/luis/projektmanagement/frontend/src/components/TodayView.vue)) kann nun zwischen *Liste*, *Tabelle* und *Gantt* gewechselt werden.
* **Sortierbare Tabelle:** Spalten wie Titel, Projekt, Status, Priorität, Fälligkeit, geplante und erfasste Stunden sind per Klick aufsteigend/absteigend sortierbar.
* **Gantt-Diagramm:** Zeigt das 25-tägige Zeitfenster für die heutigen Aufgaben des Nutzers an.
* **Unteraufgaben-Expander:** Sowohl im Tabellen- als auch im Gantt-Layout können Unteraufgaben über Chevrons inline auf- und zugeklappt werden.

### 3. Schnell-Import Center (Massenimport, E-Mail-Konvertierung & REST API)
* **Neues Modul:** [QuickImportModal.vue](file:///home/luis/projektmanagement/frontend/src/components/QuickImportModal.vue) bietet eine zentrale Benutzeroberfläche für schnelle Aufgabenerstellung.
* **TXT Bulk-Import:** Einfaches Einfügen von Zeilen (eine Zeile = eine Aufgabe) oder Ziehen einer `.txt`-Datei, um mehrere Aufgaben gleichzeitig zu generieren.
* **E-Mail zu Aufgabe:** Holt ungelöste Mails aus `mock_emails.json` ab und erlaubt das Erstellen von Aufgaben per 1-Click mit automatischem Befüllen von Titel und Beschreibung, sowie anschließender Archivierung der E-Mail.
* **Rest API Integration:** Dokumentation eines Curl-Befehls direkt im Interface zur einfachen Erstellung über HTTP POST `/backend/api.php?action=quick_create_task` unter Angabe des `X-User-Id` Headers.

### 4. Massenbearbeitung (Bulk Edit / Massen-Aktionen)
* **Standard-Tabelle:** Die Tabellenansicht ist nun standardmäßig für alle Projektansichten im Workspace aktiv.
* **Checkbox-Auswahl (Tabelle & Kanban):** 
  * Im **Tabellen-Layout** gibt es links Kontrollkästchen für die Mehrfachauswahl, inklusive Master-Checkbox im Kopf.
  * Im **Kanban-Board** wurde an jeder Karte im Kopf (neben der Priorität) ein diskretes Kontrollkästchen hinzugefügt. Dies erlaubt das Auswählen von Aufgaben direkt aus den Spalten.
* **Redesigned Floating Action Bar:** Sobald mindestens eine Aufgabe ausgewählt ist, blendet sich am unteren Bildschirmrand eine zentrierte, hochauflösende und schlanke Aktionsleiste (Glassmorphism) mit rotem Rahmen ein. Das Layout wurde grundlegend verfeinert und vereinheitlicht: Statt unübersichtlicher Nebeneinander-Darstellung wählt der Nutzer nun in einem Dropdown die gewünschte Aktion aus. Nur die jeweils erforderlichen Sekundärfelder und der Ausführungsbutton werden dynamisch eingeblendet. Dies verhindert Zeilenumbrüche und sorgt für einen extrem cleanen Look.
* **Bulk-Aktionen:**
  * **Verschieben / Kopieren:** Verschiebt oder kopiert ausgewählte Aufgaben in einen anderen Projektordner (Backend: `bulk_move_tasks` / `bulk_copy_tasks`).
  * **Massenbearbeitung (Feld ändern):** Bietet ein dynamisches Dropdown, um für alle ausgewählten Aufgaben das gewünschte Feld anzupassen (Backend: `bulk_update_tasks`):
    * **Verantwortlich:** Weist die Aufgaben einem Mitarbeiter (👤) oder Team (👥) zu bzw. entzieht die Zuweisung.
    * **Status:** Setzt den Status (Zu Tun, In Bearbeitung, Erledigt) für alle Aufgaben.
    * **Priorität:** Ändert die Priorität (Niedrig, Mittel, Hoch).
    * **Fälligkeit:** Setzt ein Fälligkeitsdatum per Kalender.
    * **Planstunden:** Ändert die veranschlagten Stunden (Soll-Stunden) für alle Aufgaben.
  * **Massen-Archivierung (Neu):** Ermöglicht Administratoren (`admin`) das gleichzeitige Archivieren aller ausgewählten Aufgaben (Voraussetzung: Status `done`). Im Frontmatter wird dabei `archived: true` gesetzt.
* **Sicherheit:** Schreibgeschützte Kontrollkästchen werden für Betrachter (`viewer`) ausgeblendet. Archivierung steht ausschließlich Admins zur Verfügung.

### 5. Projekt-Archiv für erledigte Aufgaben
* **Admin-Archivierung:** Wenn eine Aufgabe erledigt ist (`status === 'done'`), wird für Administratoren im Fußbereich des [TaskModal.vue](file:///home/luis/projektmanagement/frontend/src/components/TaskModal.vue) der Button „Archivieren“ eingeblendet.
* **Dateibasiertes Archiv:** Im Frontmatter wird das Feld `archived: true` gesetzt. Die physische `.md`-Datei verbleibt im Projektordner, wird jedoch standardmäßig aus der Standardliste ausgeblendet (Backend filtert dies automatisch in `list_tasks`).
* **Projekt-Archiv-Ansicht:** Im [WorkspaceView.vue](file:///home/luis/projektmanagement/frontend/src/components/WorkspaceView.vue) wurde dem Layout-Switcher (Kanban/Tabelle/Gantt) ein neuer Tab **„Archiv“** hinzugefügt (nur sichtbar in Einzelprojekten). Dort werden alle archivierten Aufgaben des Projekts übersichtlich aufgelistet und können per Drill-Down eingesehen werden.

### 6. Benutzer- & Teamverwaltung (RBAC) & Mobile Optimierung
* **Rollenbasiertes Menü:** Benutzer ohne Admin-Rechte (`role !== 'admin'`) bekommen den Menüpunkt „Administration“ im Header ([Header.vue](file:///home/luis/projektmanagement/frontend/src/components/Header.vue)) gar nicht erst angezeigt (vollständige Ausblendung).
* **Massen-Import Projekt-Erstellung:** Im [QuickImportModal.vue](file:///home/luis/projektmanagement/frontend/src/components/QuickImportModal.vue) können Benutzer nun über einen inline ausklappbaren Formularblock direkt neue Projektordner erstellen (inklusive Kundennummer und optionalem Elternprojekt). Das neu erstellte Projekt wird nach dem Laden automatisch als Zielordner selektiert.
* **Mobile-First Tabs:** Die Registerkarten im Import-Modal wurden für mobile Bildschirme optimiert (horizontal wischbare Tab-Leiste mit `overflow-x-auto whitespace-nowrap` und Deaktivierung der Textschrumpfung `shrink-0`).

### 7. Zeiterfassungs-Export (REST API)
* **API-Schnittstelle:** Ein neuer REST-Endpunkt `/backend/api.php?action=export_work_logs` wurde implementiert.
* **Format-Support:** Unterstützt den Export im Standard-JSON-Format sowie als Excel-kompatible UTF-8-CSV-Datei (inkl. BOM) über den URL-Parameter `&format=csv`.
* **Sicherheitsfilter (RBAC):** Administratoren exportieren die Arbeitszeiten aller Mitarbeiter; reguläre Benutzer können über den Endpunkt ausschließlich ihre eigenen Einträge abrufen.
* **cURL-Dokumentation:** Die cURL-Befehle zum Ausführen des Exports und Speichern der CSV sind direkt im REST API Tab des Schnell-Imports dokumentiert.

### 8. Mehrfachzuweisung & Benachrichtigungs-Schließbutton
* **Schließbutton in Benachrichtigungen:** Da das mobile Benachrichtigungs-Overlay fixed über die komplette Breite läuft, wurde ein dedizierter Schließbutton (X-Icon) im Header des Overlays ([Header.vue](file:///home/luis/projektmanagement/frontend/src/components/Header.vue)) integriert.
* **Mehrfachzuweisung (Mitarbeiter/Teams):**
  * Im [TaskModal.vue](file:///home/luis/projektmanagement/frontend/src/components/TaskModal.vue) wurde eine Umschalt-Option „Mehrere Personen oder Teams zuweisen“ eingebaut.
  * Bei Aktivierung wechselt das UI auf eine übersichtliche Checkbox-Auswahl aller Mitarbeiter und Teams.
  * **Verantwortungs-Warnung:** Die Bestätigungswarnung wurde auf Wunsch entfernt, da sie den Arbeitsfluss störte.
  * **Backend-Kompatibilität:** Mehrfachzuweisungen werden als kommagetrennte IDs (`assignee_users`/`assignee_teams`) im YAML-Frontmatter der Markdown-Dateien gespeichert. Die ursprünglichen Felder `assignee_user` und `assignee_team` dienen weiterhin als Fallback für die Abwärtskompatibilität in Listen und Kanban.
  * **Benachrichtigungen:** Alle zugewiesenen Nutzer (bzw. Mitglieder der zugewiesenen Teams) erhalten bei einer Neu-Zuweisung automatische Zuweisungs-Benachrichtigungen.

### 9. Admin-Backup Center (ZIP-Export)
* **API-Endpunkt:** Ein neuer REST-Endpunkt `/backend/api.php?action=download_backup` wurde implementiert (geschützt über die Rolle `admin`).
* **Verzeichnistreue Slices:** Das Backend scannt den gesamten Ordner `data/` rekursiv und packt alle `.md`-Aufgabendateien inklusive ihrer kompletten Verzeichnisbaum-Struktur (Kundenordner und Unterprojekte) in ein ZIP-Archiv.
* **Download-Button:** Im Header des Administrations-Bereichs ([AdminView.vue](file:///home/luis/projektmanagement/frontend/src/components/AdminView.vue)) wurde für Admins ein neuer Button **„Backup (.zip) herunterladen“** integriert. Dieser stößt den Download der Zip-Datei direkt im Browser an.

---

## 📌 Nächste Schritte
1. **MCP-Server E-Mail-Integration testen:** Die E-Mail-Integration ist nun im UI direkt testbar.
2. **Gantt-Diagramm Performance:** Optionale Zoom-Stufen einbauen, falls die Anzahl an Projekten/Aufgaben stark wächst.

