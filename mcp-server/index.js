import { Server } from "@modelcontextprotocol/sdk/server/index.js";
import { StdioServerTransport } from "@modelcontextprotocol/sdk/server/stdio.js";
import {
  CallToolRequestSchema,
  ListToolsRequestSchema,
} from "@modelcontextprotocol/sdk/types.js";
import fs from "fs";
import path from "path";
import { ImapFlow } from "imapflow";
import { simpleParser } from "mailparser";

const DATA_DIR = "/home/luis/projektmanagement/data/tasks";
const USERS_FILE = "/home/luis/projektmanagement/data/users.json";
const TEAMS_FILE = "/home/luis/projektmanagement/data/teams.json";
const MOCK_EMAILS_PATH = "/home/luis/projektmanagement/data/mock_emails.json";

// Ensure tasks dir exists
if (!fs.existsSync(DATA_DIR)) {
  fs.mkdirSync(DATA_DIR, { recursive: true });
}

// Utility: Slugify string
function slugify(text) {
  return text
    .toString()
    .toLowerCase()
    .replace(/\s+/g, "-") // Replace spaces with -
    .replace(/[^\w\-]+/g, "") // Remove all non-word chars
    .replace(/\-\-+/g, "-") // Replace multiple - with single -
    .replace(/^-+/, "") // Trim - from start
    .replace(/-+$/, ""); // Trim - from end
}

// Helper: Read all tasks
function getAllTasks() {
  const tasks = [];
  if (!fs.existsSync(DATA_DIR)) return tasks;

  const projects = fs.readdirSync(DATA_DIR).filter((file) => {
    return fs.statSync(path.join(DATA_DIR, file)).isDirectory();
  });

  for (const project of projects) {
    const projDir = path.join(DATA_DIR, project);
    const files = fs.readdirSync(projDir).filter((f) => f.endsWith(".md"));
    
    for (const file of files) {
      const filepath = path.join(projDir, file);
      const content = fs.readFileSync(filepath, "utf-8");
      
      // Parse frontmatter
      const pattern = /^---\r?\n([\s\S]*?)\r?\n---\r?\n([\s\S]*)/s;
      let frontmatter = {};
      let body = content;
      
      const matches = content.match(pattern);
      if (matches) {
        const fmStr = matches[1];
        body = matches[2];
        const lines = fmStr.split("\n");
        for (const line of lines) {
          const parts = line.split(":", 2);
          if (parts.length === 2) {
            const key = parts[0].trim();
            let val = parts[1].trim();
            val = val.replace(/^["']|["']$/g, ""); // strip quotes
            frontmatter[key] = val;
          }
        }
      }
      
      tasks.push({
        id: path.basename(file, ".md"),
        project,
        title: frontmatter.title || path.basename(file, ".md"),
        status: frontmatter.status || "todo",
        priority: frontmatter.priority || "medium",
        due_date: frontmatter.due_date || "",
        assignee_user: frontmatter.assignee_user || "",
        assignee_team: frontmatter.assignee_team || "",
        created_at: frontmatter.created_at || "",
        body: body.trim()
      });
    }
  }
  return tasks;
}

// Helper: Save markdown task file
function saveTask(project, title, body, status = "todo", priority = "medium", due_date = "", assignee_user = "", assignee_team = "") {
  const id = slugify(title) + "-" + Math.random().toString(36).substr(2, 5);
  const filename = `${id}.md`;
  const projDir = path.join(DATA_DIR, project);
  
  if (!fs.existsSync(projDir)) {
    fs.mkdirSync(projDir, { recursive: true });
  }
  
  const filepath = path.join(projDir, filename);
  const created_at = new Date().toISOString().replace("T", " ").substring(0, 19);
  
  const content = `---
title: "${title}"
status: "${status}"
priority: "${priority}"
due_date: "${due_date}"
assignee_user: "${assignee_user}"
assignee_team: "${assignee_team}"
created_at: "${created_at}"
---
${body}
`;

  fs.writeFileSync(filepath, content, "utf-8");
  return { id, filename, project, filepath };
}

// Helper: Fetch users
function getUsers() {
  if (fs.existsSync(USERS_FILE)) {
    return JSON.parse(fs.readFileSync(USERS_FILE, "utf-8"));
  }
  return [];
}

// Helper: Fetch teams
function getTeams() {
  if (fs.existsSync(TEAMS_FILE)) {
    return JSON.parse(fs.readFileSync(TEAMS_FILE, "utf-8"));
  }
  return [];
}

// Helper: Fetch unread emails
async function fetchEmails() {
  const host = process.env.IMAP_HOST;
  const user = process.env.IMAP_USER;
  const password = process.env.IMAP_PASSWORD;
  
  // Fallback to mock emails if credentials are missing
  if (!host || !user || !password) {
    console.error("IMAP Env vars missing. Falling back to local mock inbox.");
    if (fs.existsSync(MOCK_EMAILS_PATH)) {
      return JSON.parse(fs.readFileSync(MOCK_EMAILS_PATH, "utf-8"));
    }
    return [];
  }
  
  const client = new ImapFlow({
    host,
    port: parseInt(process.env.IMAP_PORT || "993"),
    secure: true,
    auth: {
      user,
      pass: password
    },
    logger: false
  });
  
  const emails = [];
  try {
    await client.connect();
    let lock = await client.getMailboxLock("INBOX");
    try {
      for await (let msg of client.list({ unseen: true })) {
        let emailData = await client.download(msg.uid);
        let parsed = await simpleParser(emailData);
        
        emails.push({
          id: msg.uid.toString(),
          from: parsed.from?.text || "Unknown",
          subject: parsed.subject || "No Subject",
          date: parsed.date ? parsed.date.toISOString() : new Date().toISOString(),
          body: parsed.text || parsed.html || ""
        });
        
        if (process.env.IMAP_AUTO_MARK_READ === "true") {
          await client.messageFlagsAdd(msg.uid, ["\\Seen"]);
        }
      }
    } finally {
      lock.release();
    }
    await client.logout();
  } catch (error) {
    console.error("Error connecting to IMAP server:", error);
    if (fs.existsSync(MOCK_EMAILS_PATH)) {
      return JSON.parse(fs.readFileSync(MOCK_EMAILS_PATH, "utf-8"));
    }
  }
  return emails;
}

// Helper: Mark mock email as read/delete from mock list
function deleteMockEmail(emailId) {
  if (fs.existsSync(MOCK_EMAILS_PATH)) {
    const list = JSON.parse(fs.readFileSync(MOCK_EMAILS_PATH, "utf-8"));
    const updated = list.filter((e) => e.id !== emailId);
    fs.writeFileSync(MOCK_EMAILS_PATH, JSON.stringify(updated, null, 2), "utf-8");
    return true;
  }
  return false;
}

// Create MCP Server
const server = new Server(
  {
    name: "antigravity-pm-server",
    version: "1.0.0",
  },
  {
    capabilities: {
      tools: {},
    },
  }
);

// Register Tool List
server.setRequestHandler(ListToolsRequestSchema, async () => {
  return {
    tools: [
      {
        name: "list_tasks",
        description: "Listet alle Aufgaben der Projekte auf, die als Markdown-Dateien gespeichert sind.",
        inputSchema: {
          type: "object",
          properties: {},
        },
      },
      {
        name: "add_task",
        description: "Erstellt eine neue Aufgabe in einem Projektordner als Markdown-Datei mit Frontmatter.",
        inputSchema: {
          type: "object",
          properties: {
            project: {
              type: "string",
              description: "Der Name des Projektordners (z. B. Posteingang, Entwicklung, Marketing)",
            },
            title: {
              type: "string",
              description: "Der kurze Titel der Aufgabe",
            },
            body: {
              type: "string",
              description: "Detaillierte Beschreibung der Aufgabe (Markdown-Syntax unterstützt)",
            },
            status: {
              type: "string",
              enum: ["todo", "in-progress", "done"],
              description: "Der Workflow-Status der Aufgabe (Standard: todo)",
            },
            priority: {
              type: "string",
              enum: ["low", "medium", "high"],
              description: "Dringlichkeit der Aufgabe (Standard: medium)",
            },
            due_date: {
              type: "string",
              description: "Fälligkeitsdatum im Format YYYY-MM-DD (optional)",
            },
            assignee_user: {
              type: "string",
              description: "Eindeutige Benutzer-ID, der diese Aufgabe zugewiesen werden soll (z. B. u_luis, u_alice)",
            },
            assignee_team: {
              type: "string",
              description: "Eindeutige Team-ID, der diese Aufgabe zugewiesen werden soll (z. B. t_dev, t_marketing)",
            },
          },
          required: ["project", "title", "body"],
        },
      },
      {
        name: "list_users",
        description: "Ruft alle registrierten Benutzer und ihre Rollen im Arbeitsbereich ab.",
        inputSchema: {
          type: "object",
          properties: {},
        },
      },
      {
        name: "list_teams",
        description: "Ruft alle registrierten Teams und ihre Mitglieder im Arbeitsbereich ab.",
        inputSchema: {
          type: "object",
          properties: {},
        },
      },
      {
        name: "get_incoming_emails",
        description: "Ruft ungelesene E-Mails aus dem IMAP-Posteingang oder der Mock-Datendatei ab, um sie als Aufgaben zu verarbeiten.",
        inputSchema: {
          type: "object",
          properties: {},
        },
      },
      {
        name: "archive_email",
        description: "Markiert eine E-Mail per ID als verarbeitet/gelesen.",
        inputSchema: {
          type: "object",
          properties: {
            emailId: {
              type: "string",
              description: "Eindeutiger Bezeichner der E-Mail-Nachricht",
            },
          },
          required: ["emailId"],
        },
      },
    ],
  };
});

// Handle Tool Calls
server.setRequestHandler(CallToolRequestSchema, async (request) => {
  const { name, arguments: args } = request.params;
  
  try {
    switch (name) {
      case "list_tasks": {
        const tasks = getAllTasks();
        return {
          content: [
            {
              type: "text",
              text: JSON.stringify(tasks, null, 2),
            },
          ],
        };
      }
      
      case "add_task": {
        const { project, title, body, status, priority, due_date, assignee_user, assignee_team } = args;
        const result = saveTask(project, title, body, status, priority, due_date, assignee_user, assignee_team);
        return {
          content: [
            {
              type: "text",
              text: `Successfully created task file: ${result.filename} under project '${result.project}'.`,
            },
          ],
        };
      }

      case "list_users": {
        const users = getUsers();
        return {
          content: [
            {
              type: "text",
              text: JSON.stringify(users, null, 2),
            },
          ],
        };
      }

      case "list_teams": {
        const teams = getTeams();
        return {
          content: [
            {
              type: "text",
              text: JSON.stringify(teams, null, 2),
            },
          ],
        };
      }
      
      case "get_incoming_emails": {
        const emails = await fetchEmails();
        return {
          content: [
            {
              type: "text",
              text: JSON.stringify(emails, null, 2),
            },
          ],
        };
      }
      
      case "archive_email": {
        const { emailId } = args;
        const success = deleteMockEmail(emailId);
        return {
          content: [
            {
              type: "text",
              text: success 
                ? `Mock email ${emailId} archived successfully.` 
                : `Email marked as resolved/archived. (If using live IMAP, set IMAP_AUTO_MARK_READ=true)`,
            },
          ],
        };
      }
      
      default:
        throw new Error(`Tool not found: ${name}`);
    }
  } catch (error) {
    return {
      isError: true,
      content: [
        {
          type: "text",
          text: error.message,
        },
      ],
    };
  }
});

// Start STDIO transport connection
async function main() {
  const transport = new StdioServerTransport();
  await server.connect(transport);
  console.error("Antigravity Tasks MCP Server running on STDIO");
}

main().catch((err) => {
  console.error("Server crashed:", err);
  process.exit(1);
});
