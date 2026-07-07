# Antigravity Tasks (Prototype)

A lightweight, flat-file markdown project management tool inspired by **Seeder** and **Vikunja**, built using **Vue 3**, **Tailwind CSS v4**, **PHP 8.4**, and the **Model Context Protocol (MCP)**.

## 🚀 How to Run the Prototype

To start both the PHP backend and the Vue frontend dev servers simultaneously, run:

```bash
./run.sh
```

- **Frontend UI:** [http://localhost:5173](http://localhost:5173)
- **API Backend:** [http://localhost:8000/api.php](http://localhost:8000/api.php)

---

## 📂 Project Architecture

```
projektmanagement/
├── backend/
│   └── api.php          # PHP REST API to serve JSON / parse markdown files
├── frontend/
│   ├── src/
│   │   ├── App.vue      # Vue 3 main interface (Dashboard, Today View, Kanban, Admin Panel)
│   │   └── main.js
│   ├── index.html
│   └── vite.config.js
├── data/
│   ├── tasks/           # Markdown tasks stored in project-scoped directories
│   │   ├── Inbox/
│   │   ├── Development/
│   │   └── Marketing/
│   ├── users.json       # Users database with admin/user/viewer roles
│   ├── teams.json       # Teams and department mappings
│   └── mock_emails.json # Local seed file of unread emails for agent simulation
├── mcp-server/
│   └── index.js         # Node.js MCP server exposing task, email, and member tools
└── run.sh               # One-click startup script
```

---

## 🌟 Upgraded Prototype Features

1. **Dashboard Analytics:** Visual trackers displaying overall task metrics, completion rates, and breakdown bar indicators for folder projects.
2. **Today Focus View:** Shows tasks assigned to the active user or their teams. Users can dynamically:
   - Sort tasks by **Due Date**, **Priority Weight**, or **Project Folder**.
   - Group lists by **Status**, **Project Folder**, or display a flat list.
   - Hide or show completed (`done`) tasks.
3. **User & Team Management:**
   - Simulated login dropdown to switch views between Luis (Admin), Alice (User), and Bob (Viewer).
   - Viewer role restricts saving, status dragging, and deleting tasks.
   - Admin console allows full CRUD management of Users and Teams.
4. **Dark Mode Integration:** Standard light and dark mode toggling using Tailwind v4.

---

## 🛠️ MCP Server Configuration

This project includes a built-in Model Context Protocol (MCP) server that exposes tools to your AI agent (e.g., Claude Desktop, Cursor, or Windsurf), allowing it to fetch unread emails, interpret them, and write new tasks to your local folders.

### 1. Integration Settings (Claude Desktop)
Add this snippet to your `claude_desktop_config.json`:

```json
{
  "mcpServers": {
    "antigravity-pm": {
      "command": "node",
      "args": ["/home/luis/projektmanagement/mcp-server/index.js"],
      "env": {
        "IMAP_HOST": "imap.gmail.com",
        "IMAP_USER": "your-email@gmail.com",
        "IMAP_PASSWORD": "your-app-password",
        "IMAP_PORT": "993",
        "IMAP_AUTO_MARK_READ": "true"
      }
    }
  }
}
```

*Note: If IMAP environment variables are omitted, the server will gracefully fallback to the local simulated inbox in `data/mock_emails.json`.*

### 2. Available Tools Exposed

- `list_tasks`: Scans all `.md` files in the workspace and returns parsed tasks with attributes (title, status, priority, due date, assignee, body).
- `add_task`: Saves a new task as a markdown file with frontmatter metadata.
- `list_users`: Exposes registered users and roles so the agent knows who is in the system.
- `list_teams`: Exposes teams so the agent knows available assignment groups.
- `get_incoming_emails`: Fetches unread emails from the IMAP inbox or the mock inbox.
- `archive_email`: Marks an email as processed/read so it won't be processed again.

---

## 📧 Email to Agent Workflow

When you ask your agent to *"check my email inbox and add new tasks"*, the agent performs the following actions:

1. **Fetch:** Calls `get_incoming_emails` to retrieve unread email notifications.
2. **Lookup:** Consults `list_users` and `list_teams` to retrieve IDs matching assignees mentioned in the emails.
3. **Analyze:** The agent interprets the email body (identifying the requested project, title, description, priority, and deadline).
4. **Execute:** Calls `add_task` (sending `assignee_user` and `assignee_team`) to write the parsed details directly into a `.md` file inside the appropriate project folder.
5. **Archive:** Calls `archive_email` to mark the message as parsed.
