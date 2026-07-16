# Willkommen im Wiki

Hier können Sie Dokumentationen für Ihr Projekt hinterlegen.

## Erste Schritte
- Klicken Sie auf "Bearbeiten", um diese Seite anzupassen.
- Erstellen Sie neue Seiten im Menü links.

## Diagramme mit Mermaid
Sie können Diagramme direkt in Ihre Dokumentation einbetten! Nutzen Sie dafür einen Fenced Code Block mit der Kennung `mermaid`:

```mermaid
graph TD
    A[Start] --> B(Prozess)
    B --> C{Entscheidung}
    C -->|Ja| D[Ergebnis 1]
    C -->|Nein| E[Ergebnis 2]
```
