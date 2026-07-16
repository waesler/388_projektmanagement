<script setup>
import { ref, computed, watch, onMounted, nextTick } from 'vue'
import { 
  Inbox, 
  FileText, 
  FolderPlus, 
  Plus, 
  Calendar,
  Clock,
  PlayCircle,
  CheckCircle,
  Activity,
  ListTodo,
  Table as TableIcon,
  Trash2,
  CheckSquare,
  Search,
  ChevronDown,
  MessageSquare,
  UserCheck,
  Upload,
  X,
  Archive,
  Eye,
  EyeOff,
  Copy,
  Edit,
  Save,
  ExternalLink,
  Globe,
  Key,
  Lock
} from 'lucide-vue-next'

const props = defineProps({
  projects: Array,
  selectedProject: String,
  tasks: Array,
  users: Array,
  teams: Array,
  workspaceView: String,
  filteredWorkspaceTasks: Array,
  currentUser: Object,
  isViewer: Boolean,
  apiBase: String
})

const emit = defineEmits([
  'selectProject', 
  'setWorkspaceView', 
  'openNewTaskModal', 
  'openEditTaskModal', 
  'openNewProjectModal', 
  'moveTaskStatus', 
  'deleteTask',
  'openQuickImportModal',
  'bulkActionCompleted',
  'archiveProject'
])

// Local states
const showCommentsSidebar = ref(false)
const comments = ref([])
const newCommentText = ref('')
const selectedCommentUser = ref('')

const tableSearch = ref('')
const tableSortField = ref('title')
const tableSortAsc = ref(true)

const expandedTableTasks = ref({})
const expandedKanbanTasks = ref({})
const expandedGanttTasks = ref({})

// Bulk Edit States
const selectedTaskIds = ref([])
const bulkActionProject = ref('')
const bulkActionAssignee = ref('')
const bulkActionType = ref('') // move, copy, assignee, status, priority, due_date, planned_hours, archive
const bulkActionStatus = ref('todo')
const bulkActionPriority = ref('medium')
const bulkActionDueDate = ref('')
const bulkActionPlannedHours = ref(0)

const isAdmin = computed(() => props.currentUser?.role === 'admin')

const isAllSelected = computed(() => {
  if (sortedTableTasks.value.length === 0) return false
  return sortedTableTasks.value.every(t => selectedTaskIds.value.includes(t.id))
})

const toggleSelectAll = (e) => {
  if (e.target.checked) {
    selectedTaskIds.value = sortedTableTasks.value.map(t => t.id)
  } else {
    selectedTaskIds.value = []
  }
}

// Clear selections on project change
watch(() => props.selectedProject, () => {
  selectedTaskIds.value = []
})

const executeBulkAction = async () => {
  if (selectedTaskIds.value.length === 0 || props.isViewer) return
  
  const type = bulkActionType.value
  if (!type) return
  
  try {
    let res
    if (type === 'move') {
      res = await fetch(`${props.apiBase}?action=bulk_move_tasks`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-User-Id': props.currentUser?.id || ''
        },
        body: JSON.stringify({
          task_ids: selectedTaskIds.value,
          target_project: bulkActionProject.value
        })
      })
    } else if (type === 'copy') {
      res = await fetch(`${props.apiBase}?action=bulk_copy_tasks`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-User-Id': props.currentUser?.id || ''
        },
        body: JSON.stringify({
          task_ids: selectedTaskIds.value,
          target_project: bulkActionProject.value
        })
      })
    } else if (type === 'archive') {
      if (!confirm(`${selectedTaskIds.value.length} Aufgaben archivieren? Nur erledigte Aufgaben werden archiviert.`)) {
        return
      }
      res = await fetch(`${props.apiBase}?action=bulk_update_tasks`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-User-Id': props.currentUser?.id || ''
        },
        body: JSON.stringify({
          task_ids: selectedTaskIds.value,
          updates: { archived: true }
        })
      })
    } else {
      const updates = {}
      if (type === 'assignee') {
        const val = bulkActionAssignee.value
        if (val === 'none') {
          updates.assignee_user = ''
          updates.assignee_team = ''
        } else if (val.startsWith('user:')) {
          updates.assignee_user = val.substring(5)
        } else if (val.startsWith('team:')) {
          updates.assignee_team = val.substring(5)
        }
      } else if (type === 'status') {
        updates.status = bulkActionStatus.value
      } else if (type === 'priority') {
        updates.priority = bulkActionPriority.value
      } else if (type === 'due_date') {
        updates.due_date = bulkActionDueDate.value
      } else if (type === 'planned_hours') {
        updates.planned_hours = Number(bulkActionPlannedHours.value || 0)
      }
      
      res = await fetch(`${props.apiBase}?action=bulk_update_tasks`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-User-Id': props.currentUser?.id || ''
        },
        body: JSON.stringify({
          task_ids: selectedTaskIds.value,
          updates
        })
      })
    }
    
    if (res && res.ok) {
      selectedTaskIds.value = []
      bulkActionProject.value = ''
      bulkActionAssignee.value = ''
      bulkActionType.value = ''
      bulkActionStatus.value = 'todo'
      bulkActionPriority.value = 'medium'
      bulkActionDueDate.value = ''
      bulkActionPlannedHours.value = 0
      emit('bulkActionCompleted')
    } else {
      const err = await res.json()
      alert('Fehler bei der Massenbearbeitung: ' + err.error)
    }
  } catch (err) {
    console.error('Failed to execute bulk action:', err)
  }
}

// Archive view states & logic
const archivedTasks = ref([])
const isLoadingArchived = ref(false)

const loadArchivedTasks = async () => {
  if (props.selectedProject === 'All') return
  isLoadingArchived.value = true
  try {
    const res = await fetch(`${props.apiBase}?action=list_tasks&show_archived=true`)
    if (res.ok) {
      const data = await res.json()
      archivedTasks.value = data.tasks.filter(t => t.project === props.selectedProject)
    }
  } catch (err) {
    console.error('Failed to load archived tasks:', err)
  } finally {
    isLoadingArchived.value = false
  }
}

// Project details state and logic
const projectDetails = ref({
  frontmatter: {
    repository_url: '',
    tech_stack: '',
    contact_person: ''
  },
  body: '',
  credentials: []
})
const isLoadingProjectDetails = ref(false)
const isEditingProjectDetails = ref(false)
const copiedId = ref(null)

// Project work log state
const projectWorkLog = ref([])
const isLoadingProjectWorkLog = ref(false)

const loadProjectWorkLog = async () => {
  if (!props.selectedProject || props.selectedProject === 'All') return
  isLoadingProjectWorkLog.value = true
  try {
    const res = await fetch(`${props.apiBase}?action=get_project_work_log&project=${encodeURIComponent(props.selectedProject)}`, {
      headers: {
        'X-User-Id': props.currentUser?.id || ''
      }
    })
    if (res.ok) {
      const data = await res.json()
      projectWorkLog.value = (data.work_log || []).sort(
        (a, b) => new Date(b.created_at || b.date) - new Date(a.created_at || a.date)
      )
    }
  } catch (err) {
    console.error('Fehler beim Laden des Projekt-Zeitprotokolls:', err)
  } finally {
    isLoadingProjectWorkLog.value = false
  }
}

// Wiki & Multi-page state
const wikiPages = ref([])
const currentWikiPageName = ref('Home')
const wikiPageContent = ref('')
const isEditingWiki = ref(false)

const newCredential = ref({
  environment: '',
  url: '',
  username: '',
  password: '',
  notes: ''
})
const visiblePasswords = ref({})

const loadWikiPages = async () => {
  if (!props.selectedProject || props.selectedProject === 'All') return
  try {
    const res = await fetch(`${props.apiBase}?action=list_wiki_pages&project=${encodeURIComponent(props.selectedProject)}`)
    if (res.ok) {
      const data = await res.json()
      wikiPages.value = data.pages || []
    }
  } catch (err) {
    console.error('Fehler beim Laden der Wiki-Seiten:', err)
  }
}

const loadWikiPage = async (pageName) => {
  if (!props.selectedProject || props.selectedProject === 'All') return
  try {
    const res = await fetch(`${props.apiBase}?action=get_wiki_page&project=${encodeURIComponent(props.selectedProject)}&page=${encodeURIComponent(pageName)}`)
    if (res.ok) {
      const data = await res.json()
      currentWikiPageName.value = data.page
      wikiPageContent.value = data.body
      triggerMermaid()
    }
  } catch (err) {
    console.error('Fehler beim Laden der Wiki-Seite:', err)
  }
}

const saveWikiPage = async () => {
  if (!props.selectedProject || props.selectedProject === 'All') return
  try {
    const res = await fetch(`${props.apiBase}?action=save_wiki_page`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-User-Id': props.currentUser?.id || ''
      },
      body: JSON.stringify({
        project: props.selectedProject,
        page: currentWikiPageName.value,
        body: wikiPageContent.value
      })
    })
    if (res.ok) {
      isEditingWiki.value = false
      await loadWikiPages()
      await loadWikiPage(currentWikiPageName.value)
    } else {
      const errData = await res.json()
      alert(errData.error || 'Fehler beim Speichern der Wiki-Seite.')
    }
  } catch (err) {
    console.error('Fehler beim Speichern der Wiki-Seite:', err)
  }
}

const createWikiPage = async () => {
  const name = prompt('Geben Sie den Namen der neuen Wiki-Seite ein:')
  if (!name) return
  const cleanedName = name.trim()
  if (cleanedName === '') return
  
  try {
    const res = await fetch(`${props.apiBase}?action=save_wiki_page`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-User-Id': props.currentUser?.id || ''
      },
      body: JSON.stringify({
        project: props.selectedProject,
        page: cleanedName,
        body: `# ${cleanedName}\n\nSchreiben Sie hier den Inhalt der neuen Seite...`
      })
    })
    if (res.ok) {
      await loadWikiPages()
      await loadWikiPage(cleanedName)
    }
  } catch (err) {
    console.error('Fehler beim Erstellen der Wiki-Seite:', err)
  }
}

const deleteWikiPage = async (pageName) => {
  if (pageName === 'Home') {
    alert('Die Startseite (Home) kann nicht gelöscht werden.')
    return
  }
  if (!confirm(`Möchten Sie die Seite "${pageName}" wirklich löschen?`)) return
  try {
    const res = await fetch(`${props.apiBase}?action=delete_wiki_page`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-User-Id': props.currentUser?.id || ''
      },
      body: JSON.stringify({
        project: props.selectedProject,
        page: pageName
      })
    })
    if (res.ok) {
      await loadWikiPages()
      await loadWikiPage('Home')
    }
  } catch (err) {
    console.error('Fehler beim Löschen der Wiki-Seite:', err)
  }
}

const triggerMermaid = () => {
  nextTick(() => {
    if (window.mermaid) {
      try {
        const containers = document.querySelectorAll('.mermaid')
        containers.forEach(el => {
          el.removeAttribute('data-processed')
          // Bereinige eventuelle <br>-Tags und ziehe den reinen Text
          el.innerHTML = el.innerHTML.replace(/<br\s*\/?>/gi, '\n')
          el.textContent = el.textContent
        })

        const isDark = document.documentElement.classList.contains('dark')
        window.mermaid.initialize({
          startOnLoad: false,
          theme: isDark ? 'dark' : 'default',
          securityLevel: 'loose'
        })
        window.mermaid.run()
      } catch (err) {
        console.error('Mermaid render error:', err)
      }
    }
  })
}

const loadProjectDetails = async () => {
  if (!props.selectedProject || props.selectedProject === 'All') return
  isLoadingProjectDetails.value = true
  try {
    const res = await fetch(`${props.apiBase}?action=get_project_details&project=${encodeURIComponent(props.selectedProject)}`, {
      headers: {
        'X-User-Id': props.currentUser?.id || ''
      }
    })
    if (res.ok) {
      const data = await res.json()
      projectDetails.value = {
        frontmatter: data.frontmatter || { repository_url: '', tech_stack: '', contact_person: '' },
        body: data.body || '',
        credentials: data.credentials || []
      }
    }
    
    await loadWikiPages()
    await loadWikiPage(currentWikiPageName.value || 'Home')
    
  } catch (err) {
    console.error('Fehler beim Laden der Projektdetails:', err)
  } finally {
    isLoadingProjectDetails.value = false
  }
}

const saveProjectDetails = async () => {
  if (!props.selectedProject || props.selectedProject === 'All') return
  try {
    const res = await fetch(`${props.apiBase}?action=save_project_details`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-User-Id': props.currentUser?.id || ''
      },
      body: JSON.stringify({
        project: props.selectedProject,
        frontmatter: projectDetails.value.frontmatter,
        body: projectDetails.value.body
      })
    })
    if (res.ok) {
      isEditingProjectDetails.value = false
    } else {
      const errData = await res.json()
      alert(errData.error || 'Fehler beim Speichern der Projektdaten.')
    }
  } catch (err) {
    console.error('Fehler beim Speichern der Projektdetails:', err)
  }
}

const saveCredentialsAPI = async (credsList) => {
  try {
    const res = await fetch(`${props.apiBase}?action=save_credentials`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-User-Id': props.currentUser?.id || ''
      },
      body: JSON.stringify({
        project: props.selectedProject,
        credentials: credsList
      })
    })
    if (res.ok) {
      projectDetails.value.credentials = credsList
    } else {
      const errData = await res.json()
      alert(errData.error || 'Fehler beim Speichern der Zugangsdaten.')
    }
  } catch (err) {
    console.error('Fehler beim Speichern der Zugangsdaten:', err)
  }
}

const addCredential = async () => {
  if (!newCredential.value.environment) {
    alert('Der Name der Umgebung ist erforderlich.')
    return
  }
  
  const updatedCreds = [...projectDetails.value.credentials, {
    ...newCredential.value,
    id: 'cred_' + Math.random().toString(36).substr(2, 9)
  }]
  
  await saveCredentialsAPI(updatedCreds)
  
  newCredential.value = {
    environment: '',
    url: '',
    username: '',
    password: '',
    notes: ''
  }
}

const removeCredential = async (credId) => {
  if (!confirm('Möchten Sie diese Zugangsdaten wirklich löschen?')) return
  const updatedCreds = projectDetails.value.credentials.filter(c => c.id !== credId)
  await saveCredentialsAPI(updatedCreds)
}

const togglePasswordVisibility = (id) => {
  visiblePasswords.value[id] = !visiblePasswords.value[id]
}

const copyToClipboard = (text, id) => {
  navigator.clipboard.writeText(text).then(() => {
    copiedId.value = id
    setTimeout(() => {
      copiedId.value = null
    }, 1500)
  }).catch(err => {
    console.error('Fehler beim Kopieren:', err)
  })
}

const renderMarkdown = (text) => {
  if (!text) return '<p class="text-gray-400 dark:text-gray-500 italic">Keine Dokumentation vorhanden. Klicken Sie auf "Bearbeiten", um eine hinzuzufügen.</p>'
  
  let html = text
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
  
  // Fenced Code Blocks (Mermaid)
  html = html.replace(/```mermaid\r?\n([\s\S]*?)\r?\n```/g, '<div class="mermaid">$1</div>')
  
  // Andere Fenced Code Blocks
  html = html.replace(/```(\w*)\r?\n([\s\S]*?)\r?\n```/g, '<pre class="bg-gray-150 dark:bg-black/60 p-3 rounded-lg font-mono text-[11px] overflow-x-auto my-2 border border-gray-205 dark:border-teal-950/20 text-teal-800 dark:text-teal-400">$2</pre>')
  
  // Überschriften
  html = html.replace(/^### (.*?)$/gm, '<h5 class="text-xs font-bold uppercase tracking-wider text-teal-800 dark:text-teal-400 mt-4 mb-1.5">$1</h5>')
  html = html.replace(/^## (.*?)$/gm, '<h4 class="text-sm font-extrabold text-gray-800 dark:text-gray-200 mt-5 mb-2 border-b border-gray-150 dark:border-teal-950 pb-1">$1</h4>')
  html = html.replace(/^# (.*?)$/gm, '<h3 class="text-base font-black text-gray-905 dark:text-white mt-6 mb-3">$1</h3>')
  
  html = html.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
  html = html.replace(/\*(.*?)\*/g, '<em>$1</em>')
  html = html.replace(/`(.*?)`/g, '<code class="bg-gray-100 dark:bg-black/60 px-1.5 py-0.5 rounded text-xs font-mono font-bold text-teal-700 dark:text-teal-400">$1</code>')
  html = html.replace(/\[(.*?)\]\((.*?)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer" class="text-brand dark:text-dark-brand underline hover:opacity-80 inline-flex items-center gap-0.5">$1 <span class="text-[9px]">↗</span></a>')
  html = html.replace(/^[-\*] (.*?)$/gm, '<li class="ml-4 list-disc text-xs text-gray-700 dark:text-gray-300">$1</li>')
  
  html = html.replace(/\n/g, '<br>')
  
  return html
}

watch([() => props.selectedProject, () => props.workspaceView], () => {
  if (props.workspaceView === 'archive') {
    loadArchivedTasks()
  } else if (props.workspaceView === 'info') {
    currentWikiPageName.value = 'Home'
    isEditingWiki.value = false
    isEditingProjectDetails.value = false
    loadProjectDetails()
    loadProjectWorkLog()
  }
}, { immediate: true })

const toggleTableSubtasks = (taskId) => {
  expandedTableTasks.value[taskId] = !expandedTableTasks.value[taskId]
}
const toggleKanbanSubtasks = (taskId) => {
  expandedKanbanTasks.value[taskId] = !expandedKanbanTasks.value[taskId]
}
const toggleGanttSubtasks = (taskId) => {
  expandedGanttTasks.value[taskId] = !expandedGanttTasks.value[taskId]
}

// Fetch comments helper
const loadComments = async () => {
  if (props.selectedProject === 'All') return
  try {
    const res = await fetch(`${props.apiBase}?action=get_comments&project=${encodeURIComponent(props.selectedProject)}`)
    const data = await res.json()
    if (data.comments) {
      comments.value = data.comments
    }
  } catch (err) {
    console.error('Failed loading comments:', err)
  }
}

// Watch selected project to reload comments
watch(() => props.selectedProject, () => {
  comments.value = []
  newCommentText.value = ''
  if (props.selectedProject !== 'All') {
    loadComments()
  } else {
    showCommentsSidebar.value = false
  }
})

// Trigger load on mount
onMounted(() => {
  if (props.selectedProject !== 'All') {
    loadComments()
  }
})

// Subtask calculation
const getSubtaskStats = (task) => {
  const list = task.frontmatter.subtasks || []
  let total = 0
  let done = 0
  list.forEach(s1 => {
    total++
    if (s1.done) done++
    if (s1.subtasks) {
      s1.subtasks.forEach(s2 => {
        total++
        if (s2.done) done++
      })
    }
  })
  return { total, done }
}

const formatHoursShort = (hours) => {
  if (hours === undefined || hours === null || isNaN(hours)) return '0h'
  return `${Number(hours).toFixed(1).replace('.0', '')}h`
}

const formatDateGerman = (dateStr) => {
  if (!dateStr) return ''
  const parts = dateStr.split('-')
  if (parts.length === 3) {
    return `${parts[2]}.${parts[1]}.${parts[0]}`
  }
  return dateStr
}

const getUserName = (id) => {
  const user = props.users.find(u => u.id === id)
  return user ? user.name : id
}

// Comments mentions triggers
const addMention = (userId) => {
  newCommentText.value += ` @${userId} `
}

// Post comment
const postComment = async () => {
  if (!newCommentText.value.trim() || props.selectedProject === 'All' || !props.currentUser) return
  
  try {
    const res = await fetch(`${props.apiBase}?action=add_comment`, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-User-Id': props.currentUser?.id || ''
      },
      body: JSON.stringify({
        project: props.selectedProject,
        author_id: props.currentUser.id,
        text: newCommentText.value
      })
    })
    
    if (res.ok) {
      newCommentText.value = ''
      await loadComments()
    } else {
      const err = await res.json()
      alert('Error: ' + err.error)
    }
  } catch (err) {
    console.error('Error posting comment:', err)
  }
}

// Kanban lists
const kanbanTodo = computed(() => props.filteredWorkspaceTasks.filter(t => t.frontmatter.status === 'todo'))
const kanbanInProgress = computed(() => props.filteredWorkspaceTasks.filter(t => t.frontmatter.status === 'in-progress'))
const kanbanDone = computed(() => props.filteredWorkspaceTasks.filter(t => t.frontmatter.status === 'done'))

// Table sorting
const sortedTableTasks = computed(() => {
  let list = props.filteredWorkspaceTasks.filter(t => {
    const term = tableSearch.value.toLowerCase()
    return (t.frontmatter.title || '').toLowerCase().includes(term) ||
           (t.body || '').toLowerCase().includes(term)
  })

  list.sort((a, b) => {
    let fieldA = '', fieldB = ''
    if (tableSortField.value === 'title') {
      fieldA = a.frontmatter.title || ''
      fieldB = b.frontmatter.title || ''
    } else if (tableSortField.value === 'status') {
      fieldA = a.frontmatter.status || ''
      fieldB = b.frontmatter.status || ''
    } else if (tableSortField.value === 'priority') {
      const w = { high: 3, medium: 2, low: 1 }
      fieldA = w[a.frontmatter.priority] || 0
      fieldB = w[b.frontmatter.priority] || 0
      return tableSortAsc.value ? fieldA - fieldB : fieldB - fieldA
    } else if (tableSortField.value === 'due_date') {
      fieldA = a.frontmatter.due_date || '9999-12-31'
      fieldB = b.frontmatter.due_date || '9999-12-31'
    } else if (tableSortField.value === 'project') {
      fieldA = a.project || ''
      fieldB = b.project || ''
    } else if (tableSortField.value === 'planned_hours') {
      fieldA = Number(a.frontmatter.planned_hours || 0)
      fieldB = Number(b.frontmatter.planned_hours || 0)
      return tableSortAsc.value ? fieldA - fieldB : fieldB - fieldA
    } else if (tableSortField.value === 'spent_hours') {
      fieldA = Number(a.frontmatter.spent_hours || 0)
      fieldB = Number(b.frontmatter.spent_hours || 0)
      return tableSortAsc.value ? fieldA - fieldB : fieldB - fieldA
    }
    
    const cmp = fieldA.toString().localeCompare(fieldB.toString())
    return tableSortAsc.value ? cmp : -cmp
  })

  return list
})

const toggleSort = (field) => {
  if (tableSortField.value === field) {
    tableSortAsc.value = !tableSortAsc.value
  } else {
    tableSortField.value = field
    tableSortAsc.value = true
  }
}

// Gantt Timeline Dates
const todayDate = new Date()
const timelineStart = computed(() => {
  const d = new Date(todayDate)
  d.setDate(d.getDate() - 5)
  return d
})
const timelineEnd = computed(() => {
  const d = new Date(todayDate)
  d.setDate(d.getDate() + 20)
  return d
})
const timelineDays = computed(() => {
  const days = []
  const current = new Date(timelineStart.value)
  while (current <= timelineEnd.value) {
    days.push(new Date(current))
    current.setDate(current.getDate() + 1)
  }
  return days
})

const getTaskGanttSpan = (task) => {
  const createdDateStr = (task.frontmatter.created_at || '').split(' ')[0]
  let start = new Date(createdDateStr)
  if (isNaN(start.getTime())) start = new Date(todayDate)
  
  let end = new Date(task.frontmatter.due_date)
  if (isNaN(end.getTime())) {
    end = new Date(start)
    end.setDate(end.getDate() + 3)
  }
  
  if (start < timelineStart.value) start = new Date(timelineStart.value)
  if (end > timelineEnd.value) end = new Date(timelineEnd.value)
  if (end < start) end = new Date(start)
  
  const totalDuration = timelineEnd.value - timelineStart.value
  const leftOffset = ((start - timelineStart.value) / totalDuration) * 100
  const width = ((end - start) / totalDuration) * 100
  
  return {
    left: `${Math.max(0, Math.min(100, leftOffset))}%`,
    width: `${Math.max(3, Math.min(100 - leftOffset, width))}%`
  }
}
</script>

<template>
  <div class="flex-grow flex flex-col md:flex-row min-h-0 min-w-0">
    
    <!-- LEFT SIDEBAR: Project Folders Navigation -->
    <aside class="w-full md:w-60 bg-white dark:bg-dark-surface border-r border-gray-200 dark:border-teal-950 p-6 flex-shrink-0 md:sticky md:top-[73px] md:h-[calc(100vh-73px)] overflow-y-auto">
      <div class="space-y-6">
        <div class="flex items-center justify-between">
          <span class="text-xs font-bold text-gray-400 uppercase tracking-wider">Projektordner</span>
        </div>

        <div class="space-y-1">
          <!-- All tasks button -->
          <button 
            @click="emit('selectProject', 'All')"
            :class="[
              selectedProject === 'All' 
                ? 'bg-red-55/40 dark:bg-black text-brand dark:text-dark-brand font-bold border-l-2 border-brand dark:border-dark-brand pl-2.5' 
                : 'text-gray-600 dark:text-gray-400 hover:bg-gray-50 dark:hover:bg-black/50 hover:text-gray-900 dark:hover:text-white font-medium'
            ]"
            class="w-full text-left px-3 py-2.5 rounded-lg text-xs flex items-center justify-between transition-colors cursor-pointer"
          >
            <span class="flex items-center gap-2 truncate">
              <LayoutDashboard class="h-4 w-4 text-gray-400" /> Alle Aufgaben
            </span>
            <span class="text-[10px] bg-gray-100 dark:bg-black text-gray-500 px-2 py-0.5 rounded-full font-bold">
              {{ tasks.length }}
            </span>
          </button>

          <!-- Projects folders list -->
          <div v-for="project in projects" :key="project" class="relative group">
            <button 
              @click="emit('selectProject', project)"
              :class="[
                selectedProject === project 
                  ? 'bg-red-50/50 dark:bg-black text-brand dark:text-dark-brand font-bold border-l-2 border-brand dark:border-dark-brand pl-2.5' 
                  : 'text-gray-600 dark:text-gray-400 hover:bg-gray-50 dark:hover:bg-black/50 hover:text-gray-900 dark:hover:text-white font-medium'
              ]"
              class="w-full text-left px-3 py-2.5 rounded-lg text-xs flex items-center justify-between transition-colors cursor-pointer"
            >
              <span class="flex items-center gap-2 truncate">
                <Inbox v-if="project === '100001_Posteingang'" class="h-4 w-4 text-gray-400" />
                <FileText v-else class="h-4 w-4 text-gray-400" />
                {{ project }}
              </span>
              <span class="text-[10px] bg-gray-100 dark:bg-black text-gray-500 px-2 py-0.5 rounded-full font-bold">
                {{ tasks.filter(t => t.project === project).length }}
              </span>
            </button>
          </div>
        </div>

        <button 
          v-if="!isViewer"
          @click="emit('openNewProjectModal')"
          class="w-full border border-dashed border-gray-300 dark:border-teal-950 hover:border-brand hover:text-brand dark:hover:text-dark-brand text-gray-450 px-3 py-2 rounded-lg text-xs font-semibold flex items-center justify-center gap-2 transition-colors cursor-pointer"
        >
          <FolderPlus class="h-4 w-4" /> Projektordner anlegen
        </button>
      </div>
    </aside>

    <!-- CENTER AREA: Main workspace views -->
    <main class="flex-grow p-6 md:p-8 space-y-6 overflow-x-auto min-w-0">
      
      <!-- Top header layout -->
      <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 border-b border-gray-100 dark:border-teal-950/60">
        <div>
          <h2 class="text-xl font-bold tracking-tight text-gray-900 dark:text-white flex items-center gap-2">
            {{ selectedProject === 'All' ? 'Alle Aufgaben' : selectedProject }}
            <button 
              v-if="selectedProject !== 'All'" 
              @click="showCommentsSidebar = !showCommentsSidebar"
              :class="[showCommentsSidebar ? 'text-brand dark:text-dark-brand bg-brand/10 dark:bg-dark-brand/10' : 'text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 bg-gray-50 dark:bg-black']"
              class="p-1.5 rounded-lg border border-gray-200 dark:border-teal-950/80 transition-colors flex items-center gap-1.5 cursor-pointer text-xs font-bold"
              title="Projekt-Kommentare"
            >
              <MessageSquare class="h-4 w-4" />
              <span>Kommentare</span>
            </button>
          </h2>
          <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 flex items-center gap-3">
            <span>Hier verwalten Sie Aufgaben, Phasen und zeitliche Abläufe des aktuellen Ordners.</span>
            <span v-if="filteredWorkspaceTasks.length > 0" class="text-gray-400 font-bold border-l pl-3 border-gray-200 dark:border-teal-950/40">
              Gesamtzeit: 
              <span class="text-gray-700 dark:text-gray-200">
                {{ formatHoursShort(filteredWorkspaceTasks.reduce((sum, t) => sum + Number(t.frontmatter.spent_hours || 0), 0)) }}
              </span>
              <span v-if="filteredWorkspaceTasks.reduce((sum, t) => sum + Number(t.frontmatter.planned_hours || 0), 0) > 0">
                von {{ formatHoursShort(filteredWorkspaceTasks.reduce((sum, t) => sum + Number(t.frontmatter.planned_hours || 0), 0)) }}
              </span>
            </span>
          </p>
        </div>

        <!-- Buttons, view switchers -->
        <div class="flex items-center gap-3">
          <!-- View Switcher -->
          <div class="bg-gray-100 dark:bg-black p-1 rounded-xl flex text-xs font-medium border border-transparent dark:border-teal-950">
            <button 
              @click="emit('setWorkspaceView', 'kanban')"
              :class="[workspaceView === 'kanban' ? 'bg-white dark:bg-dark-surface text-brand dark:text-dark-brand font-bold shadow-xs' : 'text-gray-500 dark:text-gray-400']"
              class="px-3 py-1.5 rounded-lg flex items-center gap-1.5 cursor-pointer transition-all"
            >
              <ListTodo class="h-3.5 w-3.5" /> Kanban
            </button>
            <button 
              @click="emit('setWorkspaceView', 'table')"
              :class="[workspaceView === 'table' ? 'bg-white dark:bg-dark-surface text-brand dark:text-dark-brand font-bold shadow-xs' : 'text-gray-500 dark:text-gray-400']"
              class="px-3 py-1.5 rounded-lg flex items-center gap-1.5 cursor-pointer transition-all"
            >
              <TableIcon class="h-3.5 w-3.5" /> Tabelle
            </button>
            <button 
              @click="emit('setWorkspaceView', 'gantt')"
              :class="[workspaceView === 'gantt' ? 'bg-white dark:bg-dark-surface text-brand dark:text-dark-brand font-bold shadow-xs' : 'text-gray-500 dark:text-gray-400']"
              class="px-3 py-1.5 rounded-lg flex items-center gap-1.5 cursor-pointer transition-all"
            >
              <Activity class="h-3.5 w-3.5" /> Gantt-Diagramm
            </button>
            <button 
              v-if="selectedProject !== 'All'"
              @click="emit('setWorkspaceView', 'archive')"
              :class="[workspaceView === 'archive' ? 'bg-white dark:bg-dark-surface text-brand dark:text-dark-brand font-bold shadow-xs' : 'text-gray-500 dark:text-gray-400']"
              class="px-3 py-1.5 rounded-lg flex items-center gap-1.5 cursor-pointer transition-all"
            >
              <Archive class="h-3.5 w-3.5" /> Archiv
            </button>
            <button 
              v-if="selectedProject !== 'All'"
              @click="emit('setWorkspaceView', 'info')"
              :class="[workspaceView === 'info' ? 'bg-white dark:bg-dark-surface text-brand dark:text-dark-brand font-bold shadow-xs' : 'text-gray-500 dark:text-gray-400']"
              class="px-3 py-1.5 rounded-lg flex items-center gap-1.5 cursor-pointer transition-all"
            >
              <FileText class="h-3.5 w-3.5" /> Projekt-Info
            </button>
          </div>

          <!-- Add Task Button -->
          <button 
            v-if="!isViewer"
            @click="emit('openNewTaskModal', selectedProject)"
            class="bg-brand dark:bg-dark-brand hover:bg-brand-hover dark:hover:bg-dark-brand-hover text-white dark:text-black px-3.5 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5 cursor-pointer shadow-xs transition-colors"
          >
            <Plus class="h-4 w-4" /> Neue Aufgabe
          </button>

          <!-- Schnell-Import Button -->
          <button 
            v-if="!isViewer"
            @click="emit('openQuickImportModal')"
            class="bg-gray-100 hover:bg-gray-200 dark:bg-black dark:hover:bg-teal-955 text-gray-700 dark:text-gray-300 border border-gray-200 dark:border-teal-950 px-3.5 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5 cursor-pointer shadow-xs transition-colors"
          >
            <Upload class="h-4 w-4" /> Schnell-Import
          </button>
        </div>
      </div>

      <!-- KANBAN BOARD SUB-VIEW -->
      <div v-if="workspaceView === 'kanban'" class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start min-w-[800px] overflow-x-auto">
        <!-- Todo Column -->
        <div class="bg-gray-150/70 dark:bg-dark-surface/30 rounded-xl p-4 flex flex-col min-h-[500px]">
          <h3 class="font-bold text-gray-600 dark:text-gray-400 flex items-center gap-2 text-xs uppercase tracking-wider mb-4 px-1">
            <PlayCircle class="h-4.5 w-4.5 text-amber-500" /> Zu Tun
          </h3>
          <div class="space-y-3 flex-grow">
            <div v-if="kanbanTodo.length === 0" class="border border-dashed border-gray-250 dark:border-teal-950/70 rounded-lg p-6 text-center text-xs text-gray-455">Keine Aufgaben.</div>
            <div 
              v-for="task in kanbanTodo" 
              :key="task.id"
              @click="emit('openEditTaskModal', task)"
              class="bg-white dark:bg-dark-surface rounded-lg p-4 shadow-xs border border-gray-200 dark:border-teal-950 hover:border-brand dark:hover:border-dark-brand hover:shadow-md transition-all group relative cursor-pointer"
            >
              <div class="flex items-start justify-between gap-2 mb-2">
                <div class="flex items-center gap-2">
                  <input 
                    v-if="!isViewer"
                    type="checkbox"
                    :value="task.id"
                    v-model="selectedTaskIds"
                    @click.stop
                    class="rounded text-brand dark:text-dark-brand focus:ring-brand cursor-pointer h-3.5 w-3.5"
                  >
                  <span 
                    :class="[
                      task.frontmatter.priority === 'high' ? 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/20 dark:text-red-300 dark:border-red-900/50' :
                      task.frontmatter.priority === 'medium' ? 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/20 dark:text-amber-300 dark:border-amber-900/50' :
                      'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-955/20 dark:text-emerald-300 dark:border-emerald-900/50'
                    ]"
                    class="text-[9px] font-bold px-1.5 py-0.5 rounded border uppercase"
                  >
                    {{ task.frontmatter.priority }}
                  </span>
                </div>
                
                <!-- Quick assignee user badge -->
                <span v-if="task.frontmatter.assignee_user" class="text-[10px] text-gray-400 flex items-center gap-0.5 bg-gray-50 dark:bg-black px-1.5 py-0.5 rounded border border-gray-150 dark:border-teal-950">
                  👤 {{ getUserName(task.frontmatter.assignee_user) }}
                </span>
              </div>
              
              <h4 class="font-bold text-gray-800 dark:text-white text-sm mb-2 group-hover:text-brand dark:group-hover:text-dark-brand transition-colors">{{ task.frontmatter.title }}</h4>
              
              <!-- Subtask & Comment counts -->
              <div class="flex flex-wrap items-center gap-3 mb-3">
                <div v-if="getSubtaskStats(task).total > 0" 
                     @click.stop="toggleKanbanSubtasks(task.id)"
                     class="text-[10px] text-gray-450 hover:text-brand dark:hover:text-dark-brand flex items-center gap-1 cursor-pointer select-none">
                  <CheckSquare class="h-3.5 w-3.5 text-brand dark:text-dark-brand" />
                  <span>{{ getSubtaskStats(task).done }}/{{ getSubtaskStats(task).total }}</span>
                  <ChevronDown class="h-3 w-3 transition-transform" :class="[expandedKanbanTasks[task.id] ? 'rotate-180' : '']" />
                </div>
                <div v-if="task.comments_count > 0" class="text-[10px] text-brand dark:text-dark-brand flex items-center gap-1 bg-brand/5 dark:bg-dark-brand/5 px-1.5 py-0.5 rounded-md border border-brand/10 dark:border-dark-brand/10">
                  <MessageSquare class="h-3.5 w-3.5" />
                  <span class="font-bold">{{ task.comments_count }}</span>
                </div>
                <div v-if="task.frontmatter.planned_hours > 0 || task.frontmatter.spent_hours > 0 || task.frontmatter.timer_start" 
                     :class="[
                       task.frontmatter.timer_start 
                         ? 'bg-red-50 dark:bg-red-955/20 text-red-500 border-red-200 dark:border-red-900/50 animate-pulse font-bold' 
                         : (task.frontmatter.planned_hours > 0 && task.frontmatter.spent_hours > task.frontmatter.planned_hours ? 'bg-red-50 dark:bg-red-955/10 text-red-500 border-red-150 dark:border-red-950/50' : 'text-gray-450')
                     ]"
                     class="text-[10px] flex items-center gap-1 bg-gray-50 dark:bg-black px-1.5 py-0.5 rounded-md border border-gray-150 dark:border-teal-950 select-none">
                  <Clock class="h-3 w-3" />
                  <span>{{ formatHoursShort(task.frontmatter.spent_hours) }}{{ task.frontmatter.planned_hours > 0 ? ' / ' + formatHoursShort(task.frontmatter.planned_hours) : '' }}</span>
                  <span v-if="task.frontmatter.timer_start" class="h-1.5 w-1.5 bg-red-500 rounded-full inline-block animate-ping"></span>
                </div>
              </div>
              
              <!-- Expanded Subtasks inside card -->
              <div v-if="expandedKanbanTasks[task.id]" class="mt-3 pt-3 border-t border-gray-150 dark:border-teal-950/40 space-y-2 text-[10px] select-none">
                <div v-for="sub1 in task.frontmatter.subtasks" :key="sub1.id" class="space-y-1">
                  <div class="flex items-center gap-1.5">
                    <input type="checkbox" :checked="sub1.done" disabled class="rounded text-brand h-3 w-3">
                    <span :class="[sub1.done ? 'line-through text-gray-400 dark:text-gray-500' : 'text-gray-700 dark:text-gray-300 font-bold']">{{ sub1.title }}</span>
                  </div>
                  <!-- Nested Level 2 -->
                  <div v-if="sub1.subtasks && sub1.subtasks.length > 0" class="pl-4 space-y-1 border-l border-gray-200 dark:border-teal-950/60 ml-1">
                    <div v-for="sub2 in sub1.subtasks" :key="sub2.id" class="flex items-center gap-1.5">
                      <input type="checkbox" :checked="sub2.done" disabled class="rounded text-brand h-2.5 w-2.5">
                      <span :class="[sub2.done ? 'line-through text-gray-400 dark:text-gray-550' : 'text-gray-605 dark:text-gray-400']">{{ sub2.title }}</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <div class="flex items-center justify-between text-[10px] text-gray-400 dark:text-gray-500 pt-3 border-t border-gray-100 dark:border-teal-950/70">
                <span class="flex items-center gap-1 bg-gray-50 dark:bg-black px-1.5 py-0.5 rounded border border-gray-100 dark:border-teal-950">
                  <Inbox v-if="task.project === '100001_Posteingang'" class="h-3 w-3" /> <FileText v-else class="h-3 w-3" /> {{ task.project }}
                </span>
                <span v-if="task.frontmatter.due_date" class="flex items-center gap-0.5 font-medium text-amber-600">
                  <Calendar class="h-3 w-3" /> {{ formatDateGerman(task.frontmatter.due_date) }}
                </span>
              </div>
            </div>
          </div>
        </div>

        <!-- In Progress Column -->
        <div class="bg-gray-150/70 dark:bg-dark-surface/30 rounded-xl p-4 flex flex-col min-h-[500px]">
          <h3 class="font-bold text-gray-600 dark:text-gray-400 flex items-center gap-2 text-xs uppercase tracking-wider mb-4 px-1">
            <Clock class="h-4.5 w-4.5 text-brand dark:text-dark-brand" /> In Bearbeitung
          </h3>
          <div class="space-y-3 flex-grow">
            <div v-if="kanbanInProgress.length === 0" class="border border-dashed border-gray-250 dark:border-teal-950/70 rounded-lg p-6 text-center text-xs text-gray-455">Keine laufenden Aufgaben.</div>
            <div 
              v-for="task in kanbanInProgress" 
              :key="task.id"
              @click="emit('openEditTaskModal', task)"
              class="bg-white dark:bg-dark-surface rounded-lg p-4 shadow-xs border border-gray-200 dark:border-teal-950 hover:border-brand dark:hover:border-dark-brand hover:shadow-md transition-all group relative cursor-pointer"
            >
              <div class="flex items-start justify-between gap-2 mb-2">
                <div class="flex items-center gap-2">
                  <input 
                    v-if="!isViewer"
                    type="checkbox"
                    :value="task.id"
                    v-model="selectedTaskIds"
                    @click.stop
                    class="rounded text-brand dark:text-dark-brand focus:ring-brand cursor-pointer h-3.5 w-3.5"
                  >
                  <span 
                    :class="[
                      task.frontmatter.priority === 'high' ? 'bg-red-55/15 text-red-700 border-red-200 dark:bg-red-955/20 dark:text-red-300 dark:border-red-900/50' :
                      task.frontmatter.priority === 'medium' ? 'bg-amber-55/15 text-amber-700 border-amber-200 dark:bg-amber-955/20 dark:text-amber-350 dark:border-amber-900/50' :
                      'bg-emerald-55/15 text-emerald-700 border-emerald-200 dark:bg-emerald-955/20 dark:text-emerald-300 dark:border-red-900/50'
                    ]"
                    class="text-[9px] font-bold px-1.5 py-0.5 rounded border uppercase"
                  >
                    {{ task.frontmatter.priority }}
                  </span>
                </div>
                <span v-if="task.frontmatter.assignee_user" class="text-[10px] text-gray-400 flex items-center gap-0.5 bg-gray-50 dark:bg-black px-1.5 py-0.5 rounded border border-gray-150 dark:border-teal-950">
                  👤 {{ getUserName(task.frontmatter.assignee_user) }}
                </span>
              </div>
              <h4 class="font-bold text-gray-800 dark:text-white text-sm mb-2 group-hover:text-brand dark:group-hover:text-dark-brand transition-colors">{{ task.frontmatter.title }}</h4>
              
              <!-- Subtask & Comment counts -->
              <div class="flex flex-wrap items-center gap-3 mb-3">
                <div v-if="getSubtaskStats(task).total > 0" 
                     @click.stop="toggleKanbanSubtasks(task.id)"
                     class="text-[10px] text-gray-450 hover:text-brand dark:hover:text-dark-brand flex items-center gap-1 cursor-pointer select-none">
                  <CheckSquare class="h-3.5 w-3.5 text-brand dark:text-dark-brand" />
                  <span>{{ getSubtaskStats(task).done }}/{{ getSubtaskStats(task).total }}</span>
                  <ChevronDown class="h-3 w-3 transition-transform" :class="[expandedKanbanTasks[task.id] ? 'rotate-180' : '']" />
                </div>
                <div v-if="task.comments_count > 0" class="text-[10px] text-brand dark:text-dark-brand flex items-center gap-1 bg-brand/5 dark:bg-dark-brand/5 px-1.5 py-0.5 rounded-md border border-brand/10 dark:border-dark-brand/10">
                  <MessageSquare class="h-3.5 w-3.5" />
                  <span class="font-bold">{{ task.comments_count }}</span>
                </div>
                <div v-if="task.frontmatter.planned_hours > 0 || task.frontmatter.spent_hours > 0 || task.frontmatter.timer_start" 
                     :class="[
                       task.frontmatter.timer_start 
                         ? 'bg-red-50 dark:bg-red-955/20 text-red-500 border-red-200 dark:border-red-900/50 animate-pulse font-bold' 
                         : (task.frontmatter.planned_hours > 0 && task.frontmatter.spent_hours > task.frontmatter.planned_hours ? 'bg-red-50 dark:bg-red-955/10 text-red-500 border-red-150 dark:border-red-955/50' : 'text-gray-450')
                     ]"
                     class="text-[10px] flex items-center gap-1 bg-gray-50 dark:bg-black px-1.5 py-0.5 rounded-md border border-gray-150 dark:border-teal-950 select-none">
                  <Clock class="h-3 w-3" />
                  <span>{{ formatHoursShort(task.frontmatter.spent_hours) }}{{ task.frontmatter.planned_hours > 0 ? ' / ' + formatHoursShort(task.frontmatter.planned_hours) : '' }}</span>
                  <span v-if="task.frontmatter.timer_start" class="h-1.5 w-1.5 bg-red-500 rounded-full inline-block animate-ping"></span>
                </div>
              </div>
              
              <!-- Expanded Subtasks inside card -->
              <div v-if="expandedKanbanTasks[task.id]" class="mt-3 pt-3 border-t border-gray-150 dark:border-teal-950/40 space-y-2 text-[10px] select-none">
                <div v-for="sub1 in task.frontmatter.subtasks" :key="sub1.id" class="space-y-1">
                  <div class="flex items-center gap-1.5">
                    <input type="checkbox" :checked="sub1.done" disabled class="rounded text-brand h-3 w-3">
                    <span :class="[sub1.done ? 'line-through text-gray-400 dark:text-gray-550' : 'text-gray-700 dark:text-gray-300 font-bold']">{{ sub1.title }}</span>
                  </div>
                  <!-- Nested Level 2 -->
                  <div v-if="sub1.subtasks && sub1.subtasks.length > 0" class="pl-4 space-y-1 border-l border-gray-200 dark:border-teal-950/60 ml-1">
                    <div v-for="sub2 in sub1.subtasks" :key="sub2.id" class="flex items-center gap-1.5">
                      <input type="checkbox" :checked="sub2.done" disabled class="rounded text-brand h-2.5 w-2.5">
                      <span :class="[sub2.done ? 'line-through text-gray-400 dark:text-gray-550' : 'text-gray-605 dark:text-gray-400']">{{ sub2.title }}</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <div class="flex items-center justify-between text-[10px] text-gray-400 dark:text-gray-555 pt-3 border-t border-gray-100 dark:border-teal-950/70">
                <span class="flex items-center gap-1 bg-gray-50 dark:bg-black px-1.5 py-0.5 rounded border border-gray-100 dark:border-teal-950">
                  <Inbox v-if="task.project === '100001_Posteingang'" class="h-3 w-3" /> <FileText v-else class="h-3 w-3" /> {{ task.project }}
                </span>
                <span v-if="task.frontmatter.due_date" class="flex items-center gap-0.5 font-medium text-amber-600">
                  <Calendar class="h-3 w-3" /> {{ formatDateGerman(task.frontmatter.due_date) }}
                </span>
              </div>
            </div>
          </div>
        </div>

        <!-- Done Column -->
        <div class="bg-gray-150/70 dark:bg-dark-surface/30 rounded-xl p-4 flex flex-col min-h-[500px]">
          <h3 class="font-bold text-gray-600 dark:text-gray-400 flex items-center gap-2 text-xs uppercase tracking-wider mb-4 px-1">
            <CheckCircle class="h-4.5 w-4.5 text-emerald-600" /> Erledigt
          </h3>
          <div class="space-y-3 flex-grow">
            <div v-if="kanbanDone.length === 0" class="border border-dashed border-gray-250 dark:border-teal-950/70 rounded-lg p-6 text-center text-xs text-gray-455">Keine erledigten Aufgaben.</div>
            <div 
              v-for="task in kanbanDone" 
              :key="task.id"
              @click="emit('openEditTaskModal', task)"
              class="bg-white dark:bg-dark-surface rounded-lg p-4 shadow-xs border border-gray-200 dark:border-teal-950 hover:border-brand dark:hover:border-dark-brand hover:shadow-md transition-all group relative cursor-pointer"
            >
              <div class="flex items-start justify-between gap-2 mb-2">
                <div class="flex items-center gap-2">
                  <input 
                    v-if="!isViewer"
                    type="checkbox"
                    :value="task.id"
                    v-model="selectedTaskIds"
                    @click.stop
                    class="rounded text-brand dark:text-dark-brand focus:ring-brand cursor-pointer h-3.5 w-3.5"
                  >
                  <span class="bg-emerald-55/15 text-emerald-700 dark:bg-emerald-955/20 dark:text-emerald-300 border border-emerald-250 dark:border-teal-900/50 px-2 py-0.5 rounded text-[10px] font-bold uppercase select-none">ERLEDIGT</span>
                </div>
                <span v-if="task.frontmatter.assignee_user" class="text-[10px] text-gray-450 dark:text-gray-500 flex items-center gap-0.5 bg-gray-50 dark:bg-black px-1.5 py-0.5 rounded border border-gray-150 dark:border-teal-950">
                  👤 {{ getUserName(task.frontmatter.assignee_user) }}
                </span>
              </div>
              <h4 class="font-bold text-gray-550 dark:text-gray-500 line-through text-sm mb-2 group-hover:text-brand transition-colors">{{ task.frontmatter.title }}</h4>
              
              <!-- Subtask & Comment counts -->
              <div class="flex flex-wrap items-center gap-3 mb-3">
                <div v-if="getSubtaskStats(task).total > 0" 
                     @click.stop="toggleKanbanSubtasks(task.id)"
                     class="text-[10px] text-gray-450 hover:text-brand dark:hover:text-dark-brand flex items-center gap-1 cursor-pointer select-none">
                  <CheckSquare class="h-3.5 w-3.5 text-brand dark:text-dark-brand" />
                  <span>{{ getSubtaskStats(task).done }}/{{ getSubtaskStats(task).total }}</span>
                  <ChevronDown class="h-3 w-3 transition-transform" :class="[expandedKanbanTasks[task.id] ? 'rotate-180' : '']" />
                </div>
                <div v-if="task.comments_count > 0" class="text-[10px] text-brand dark:text-dark-brand flex items-center gap-1 bg-brand/5 dark:bg-dark-brand/5 px-1.5 py-0.5 rounded-md border border-brand/10 dark:border-dark-brand/10">
                  <MessageSquare class="h-3.5 w-3.5" />
                  <span class="font-bold">{{ task.comments_count }}</span>
                </div>
                <div v-if="task.frontmatter.planned_hours > 0 || task.frontmatter.spent_hours > 0 || task.frontmatter.timer_start" 
                     :class="[
                       task.frontmatter.timer_start 
                         ? 'bg-red-55/15 text-red-700 border-red-200 dark:bg-red-955/20 dark:text-red-300 dark:border-red-900/50 animate-pulse font-bold' 
                         : (task.frontmatter.planned_hours > 0 && task.frontmatter.spent_hours > task.frontmatter.planned_hours ? 'bg-red-55/15 text-red-700 border-red-150 dark:border-red-955/55' : 'text-gray-450')
                     ]"
                     class="text-[10px] flex items-center gap-1 bg-gray-50 dark:bg-black px-1.5 py-0.5 rounded-md border border-gray-150 dark:border-teal-950 select-none">
                  <Clock class="h-3 w-3" />
                  <span>{{ formatHoursShort(task.frontmatter.spent_hours) }}{{ task.frontmatter.planned_hours > 0 ? ' / ' + formatHoursShort(task.frontmatter.planned_hours) : '' }}</span>
                  <span v-if="task.frontmatter.timer_start" class="h-1.5 w-1.5 bg-red-500 rounded-full inline-block animate-ping"></span>
                </div>
              </div>
              
              <!-- Expanded Subtasks inside card -->
              <div v-if="expandedKanbanTasks[task.id]" class="mt-3 pt-3 border-t border-gray-150 dark:border-teal-950/40 space-y-2 text-[10px] select-none">
                <div v-for="sub1 in task.frontmatter.subtasks" :key="sub1.id" class="space-y-1">
                  <div class="flex items-center gap-1.5">
                    <input type="checkbox" :checked="sub1.done" disabled class="rounded text-brand h-3 w-3">
                    <span :class="[sub1.done ? 'line-through text-gray-400 dark:text-gray-550' : 'text-gray-700 dark:text-gray-300 font-bold']">{{ sub1.title }}</span>
                  </div>
                  <!-- Nested Level 2 -->
                  <div v-if="sub1.subtasks && sub1.subtasks.length > 0" class="pl-4 space-y-1 border-l border-gray-200 dark:border-teal-950/60 ml-1">
                    <div v-for="sub2 in sub1.subtasks" :key="sub2.id" class="flex items-center gap-1.5">
                      <input type="checkbox" :checked="sub2.done" disabled class="rounded text-brand h-2.5 w-2.5">
                      <span :class="[sub2.done ? 'line-through text-gray-400 dark:text-gray-550' : 'text-gray-605 dark:text-gray-400']">{{ sub2.title }}</span>
                    </div>
                  </div>
                </div>
              </div>
              
              <div class="flex items-center justify-between text-[10px] text-gray-400 dark:text-gray-550 pt-3 border-t border-gray-100 dark:border-teal-950/70">
                <span class="flex items-center gap-1 bg-gray-50 dark:bg-black px-1.5 py-0.5 rounded border border-gray-100 dark:border-teal-950">
                  <Inbox v-if="task.project === '100001_Posteingang'" class="h-3 w-3" /> <FileText v-else class="h-3 w-3" /> {{ task.project }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- TABLE / LIST VIEW SUB-VIEW -->
      <div v-if="workspaceView === 'table'" class="bg-white dark:bg-dark-surface border border-gray-200 dark:border-teal-950 rounded-2xl p-6 shadow-xs flex-grow flex flex-col min-w-0">
        <!-- Search bar inside table -->
        <div class="flex items-center gap-3 bg-gray-50 dark:bg-black border border-gray-200 dark:border-teal-950 rounded-xl px-3.5 py-2 mb-6">
          <Search class="h-4.5 w-4.5 text-gray-400" />
          <input 
            v-model="tableSearch" 
            type="text" 
            placeholder="Aufgaben durchsuchen (Titel, Beschreibung)..." 
            class="bg-transparent border-none text-xs w-full focus:outline-hidden text-gray-800 dark:text-gray-200"
          >
        </div>

        <div class="overflow-x-auto min-w-0">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="border-b border-gray-200 dark:border-teal-950 text-gray-400 select-none">
                <th v-if="!isViewer" class="py-3 px-2 font-bold w-10">
                  <input 
                    type="checkbox" 
                    :checked="isAllSelected"
                    @change="toggleSelectAll"
                    class="rounded text-brand dark:text-dark-brand focus:ring-brand cursor-pointer"
                  >
                </th>
                <th @click="toggleSort('title')" class="py-3 px-2 font-bold cursor-pointer hover:text-gray-700 dark:hover:text-gray-200">
                  Titel <ChevronDown v-if="tableSortField === 'title'" class="h-3.5 w-3.5 inline-block transition-transform" :class="[tableSortAsc ? '' : 'rotate-180']" />
                </th>
                <th @click="toggleSort('project')" class="py-3 px-2 font-bold cursor-pointer hover:text-gray-700 dark:hover:text-gray-200">
                  Projekt <ChevronDown v-if="tableSortField === 'project'" class="h-3.5 w-3.5 inline-block transition-transform" :class="[tableSortAsc ? '' : 'rotate-180']" />
                </th>
                <th @click="toggleSort('status')" class="py-3 px-2 font-bold cursor-pointer hover:text-gray-700 dark:hover:text-gray-200">
                  Status <ChevronDown v-if="tableSortField === 'status'" class="h-3.5 w-3.5 inline-block transition-transform" :class="[tableSortAsc ? '' : 'rotate-180']" />
                </th>
                <th @click="toggleSort('priority')" class="py-3 px-2 font-bold cursor-pointer hover:text-gray-700 dark:hover:text-gray-200">
                  Priorität <ChevronDown v-if="tableSortField === 'priority'" class="h-3.5 w-3.5 inline-block transition-transform" :class="[tableSortAsc ? '' : 'rotate-180']" />
                </th>
                <th @click="toggleSort('due_date')" class="py-3 px-2 font-bold cursor-pointer hover:text-gray-700 dark:hover:text-gray-200">
                  Fälligkeit <ChevronDown v-if="tableSortField === 'due_date'" class="h-3.5 w-3.5 inline-block" :class="[tableSortAsc ? '' : 'rotate-180']" />
                </th>
                <th class="py-3 px-2 font-bold">Verantwortlich</th>
                <th @click="toggleSort('planned_hours')" class="py-3 px-2 font-bold cursor-pointer hover:text-gray-700 dark:hover:text-gray-200">
                  Plan <ChevronDown v-if="tableSortField === 'planned_hours'" class="h-3.5 w-3.5 inline-block" :class="[tableSortAsc ? '' : 'rotate-180']" />
                </th>
                <th @click="toggleSort('spent_hours')" class="py-3 px-2 font-bold cursor-pointer hover:text-gray-700 dark:hover:text-gray-200">
                  Erfasst <ChevronDown v-if="tableSortField === 'spent_hours'" class="h-3.5 w-3.5 inline-block" :class="[tableSortAsc ? '' : 'rotate-180']" />
                </th>
                 <th class="py-3 px-2 font-bold">Unteraufgaben</th>
                <th class="py-3 px-2 font-bold">Kommentare</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-teal-950/70">
              <template v-for="task in sortedTableTasks" :key="task.id">
                <tr 
                  @click="emit('openEditTaskModal', task)"
                  class="hover:bg-gray-50/50 dark:hover:bg-black/35 cursor-pointer transition-all border-b border-gray-100 dark:border-teal-950/40"
                  :class="[expandedTableTasks[task.id] ? 'bg-gray-50/20 dark:bg-black/10' : '', selectedTaskIds.includes(task.id) ? 'bg-brand/5 dark:bg-dark-brand/5' : '']"
                >
                  <td v-if="!isViewer" class="py-4 px-2 w-10 text-center" @click.stop>
                    <input 
                      type="checkbox" 
                      v-model="selectedTaskIds"
                      :value="task.id"
                      class="rounded text-brand dark:text-dark-brand focus:ring-brand cursor-pointer"
                    >
                  </td>
                  <td class="py-4 px-2 font-bold text-gray-800 dark:text-gray-200">
                    <div class="flex items-center gap-1.5">
                      <button 
                        v-if="getSubtaskStats(task).total > 0"
                        @click.stop="toggleTableSubtasks(task.id)"
                        class="p-0.5 rounded hover:bg-gray-150 dark:hover:bg-teal-950/60 transition-colors text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 cursor-pointer"
                      >
                        <ChevronDown class="h-3.5 w-3.5 transition-transform" :class="[expandedTableTasks[task.id] ? 'rotate-180' : '']" />
                      </button>
                      <span v-else class="w-4.5 inline-block"></span>
                      <span>{{ task.frontmatter.title }}</span>
                    </div>
                  </td>
                  <td class="py-4 px-2 text-gray-500 truncate max-w-[120px]">{{ task.project }}</td>
                  <td class="py-4 px-2 capitalize">
                    <span 
                      :class="[
                        task.frontmatter.status === 'todo' ? 'bg-amber-100 text-amber-800 dark:bg-amber-955/20 dark:text-amber-350' :
                        task.frontmatter.status === 'in-progress' ? 'bg-brand/10 text-brand dark:bg-dark-brand/10 dark:text-dark-brand' :
                        'bg-emerald-100 text-emerald-800 dark:bg-emerald-955/20 dark:text-emerald-350'
                      ]"
                      class="px-2 py-0.5 rounded font-bold text-[10px]"
                    >
                      {{ task.frontmatter.status === 'todo' ? 'Zu Tun' : task.frontmatter.status === 'in-progress' ? 'In Bearbeitung' : 'Erledigt' }}
                    </span>
                  </td>
                  <td class="py-4 px-2 capitalize">
                    <span 
                      :class="[
                        task.frontmatter.priority === 'high' ? 'bg-red-50 text-red-700 dark:bg-red-955/20 dark:text-red-300' :
                        task.frontmatter.priority === 'medium' ? 'bg-amber-50 text-amber-700 dark:bg-amber-955/20 dark:text-amber-350' :
                        'bg-emerald-55/15 text-emerald-700 dark:bg-emerald-955/20 dark:text-emerald-300'
                      ]"
                      class="px-2 py-0.5 rounded font-bold text-[10px]"
                    >
                      {{ task.frontmatter.priority }}
                    </span>
                  </td>
                  <td class="py-4 px-2 text-gray-500 font-medium">{{ formatDateGerman(task.frontmatter.due_date) || 'Kein Datum' }}</td>
                  <td class="py-4 px-2 font-semibold text-gray-600 dark:text-gray-300">
                    <span v-if="task.frontmatter.assignee_user">👤 {{ getUserName(task.frontmatter.assignee_user) }}</span>
                    <span v-else-if="task.frontmatter.assignee_team">👥 {{ props.teams.find(t=>t.id===task.frontmatter.assignee_team)?.name || task.frontmatter.assignee_team }}</span>
                    <span v-else class="text-gray-400 font-normal">Niemand</span>
                  </td>
                  <td class="py-4 px-2 text-gray-500 font-medium">{{ formatHoursShort(task.frontmatter.planned_hours) }}</td>
                  <td class="py-4 px-2">
                    <div 
                      :class="[
                        task.frontmatter.timer_start 
                          ? 'text-red-500 font-bold animate-pulse' 
                          : (task.frontmatter.planned_hours > 0 && task.frontmatter.spent_hours > task.frontmatter.planned_hours ? 'text-red-55/90 font-bold' : 'text-gray-600 dark:text-gray-300')
                      ]"
                      class="font-semibold flex items-center gap-1"
                    >
                      <span>{{ formatHoursShort(task.frontmatter.spent_hours) }}</span>
                      <span v-if="task.frontmatter.timer_start" class="h-1.5 w-1.5 bg-red-500 rounded-full inline-block animate-ping"></span>
                    </div>
                  </td>
                  <td class="py-4 px-2">
                    <span v-if="getSubtaskStats(task).total > 0" class="text-xs text-gray-500 dark:text-gray-400 font-medium">
                      {{ getSubtaskStats(task).done }}/{{ getSubtaskStats(task).total }} erledigt
                    </span>
                    <span v-else class="text-gray-350">-</span>
                  </td>
                  <td class="py-4 px-2">
                    <span v-if="task.comments_count > 0" class="flex items-center gap-1 font-bold text-brand dark:text-dark-brand">
                      <MessageSquare class="h-3.5 w-3.5" /> {{ task.comments_count }}
                    </span>
                    <span v-else class="text-gray-350">-</span>
                  </td>
                </tr>
                <tr v-if="expandedTableTasks[task.id] && getSubtaskStats(task).total > 0" class="bg-gray-50/20 dark:bg-black/10 select-none">
                  <td :colspan="isViewer ? 10 : 11" class="py-3 px-6">
                    <div class="pl-8 py-2 border-l-2 border-brand/35 dark:border-dark-brand/35 space-y-2 text-[11px] text-left">
                      <div v-for="sub1 in task.frontmatter.subtasks" :key="sub1.id" class="space-y-1">
                        <div class="flex items-center gap-2">
                          <input type="checkbox" :checked="sub1.done" disabled class="rounded text-brand h-3.5 w-3.5">
                          <span :class="[sub1.done ? 'line-through text-gray-400 dark:text-gray-550' : 'text-gray-700 dark:text-gray-200 font-bold']">{{ sub1.title }}</span>
                        </div>
                        <!-- Nested Level 2 -->
                        <div v-if="sub1.subtasks && sub1.subtasks.length > 0" class="pl-6 space-y-1 border-l border-gray-200 dark:border-teal-950/60 ml-1.5">
                          <div v-for="sub2 in sub1.subtasks" :key="sub2.id" class="flex items-center gap-2">
                            <input type="checkbox" :checked="sub2.done" disabled class="rounded text-brand h-3 w-3">
                            <span :class="[sub2.done ? 'line-through text-gray-400 dark:text-gray-550' : 'text-gray-600 dark:text-gray-350']">{{ sub2.title }}</span>
                          </div>
                        </div>
                      </div>
                    </div>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </div>

      <!-- GANTT CHART TIMELINE SUB-VIEW -->
      <div v-if="workspaceView === 'gantt'" class="bg-white dark:bg-dark-surface border border-gray-200 dark:border-teal-950 rounded-2xl p-6 shadow-xs flex-grow flex flex-col min-w-[900px]">
        <div class="flex items-center gap-2 text-xs text-gray-500 mb-4 bg-gray-50 dark:bg-black p-3 rounded-xl border border-gray-200 dark:border-teal-950/50">
          <Calendar class="h-4 w-4 text-brand dark:text-dark-brand" /> 
          <span>Darstellung eines 25-tägigen Zeitfensters. Die Balken reichen vom Erstellungsdatum (bzw. Standard-Offset) bis zum Fälligkeitstermin.</span>
        </div>

        <div class="flex flex-col border border-gray-200 dark:border-teal-950 rounded-xl overflow-hidden">
          
          <!-- Gantt Header -->
          <div class="flex border-b border-gray-200 dark:border-teal-950 bg-gray-50 dark:bg-black select-none text-[10px] font-bold text-gray-500">
            <div class="w-64 border-r border-gray-200 dark:border-teal-950 p-3 shrink-0 uppercase tracking-wider text-gray-400">Aufgabe</div>
            <div class="flex-grow flex relative">
              <div 
                v-for="day in timelineDays" 
                :key="day.getTime()" 
                :class="[day.getDate() === todayDate.getDate() && day.getMonth() === todayDate.getMonth() ? 'bg-brand/10 text-brand dark:text-dark-brand font-black' : '']"
                class="flex-1 text-center py-3 border-r border-gray-150 dark:border-teal-950/40 flex flex-col justify-center items-center shrink-0 min-w-0"
              >
                <span>{{ day.toLocaleDateString('de-DE', { weekday: 'narrow' }) }}</span>
                <span class="mt-0.5 text-[9px]">{{ day.getDate() }}</span>
              </div>
            </div>
          </div>

          <!-- Gantt Grid Rows -->
          <div class="divide-y divide-gray-100 dark:divide-teal-950/70">
            <div v-if="filteredWorkspaceTasks.length === 0" class="text-center py-12 text-gray-400 text-xs">Keine Aufgaben in diesem Projektordner vorhanden.</div>
            <div 
              v-else
              v-for="task in filteredWorkspaceTasks" 
              :key="task.id"
              @click="emit('openEditTaskModal', task)"
              class="flex hover:bg-gray-50/50 dark:hover:bg-black/30 transition-colors cursor-pointer group"
            >
              <div class="w-64 border-r border-gray-200 dark:border-teal-950 p-3 shrink-0 flex flex-col justify-center min-w-0">
                <div class="flex items-center justify-between w-full">
                  <div class="flex items-center gap-1.5 min-w-0">
                    <button 
                      v-if="getSubtaskStats(task).total > 0"
                      @click.stop="toggleGanttSubtasks(task.id)"
                      class="p-0.5 rounded hover:bg-gray-150 dark:hover:bg-teal-950/60 transition-colors text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 cursor-pointer"
                    >
                      <ChevronDown class="h-3.5 w-3.5 transition-transform" :class="[expandedGanttTasks[task.id] ? 'rotate-180' : '']" />
                    </button>
                    <span v-else class="w-4.5 inline-block"></span>
                    <span class="font-bold text-xs text-gray-800 dark:text-gray-200 group-hover:text-brand dark:group-hover:text-dark-brand truncate transition-colors">{{ task.frontmatter.title }}</span>
                  </div>
                  <span 
                    :class="[
                      task.frontmatter.priority === 'high' ? 'bg-red-100 text-red-800 dark:bg-red-955/20 dark:text-red-300' :
                      task.frontmatter.priority === 'medium' ? 'bg-amber-100 text-amber-800 dark:bg-amber-955/20 dark:text-amber-300' :
                      'bg-emerald-100 text-emerald-800 dark:bg-emerald-955/20 dark:text-emerald-300'
                    ]"
                    class="text-[9px] font-bold px-1.5 py-0.2 rounded scale-90 shrink-0"
                  >
                    {{ task.frontmatter.priority === 'high' ? 'H' : task.frontmatter.priority === 'medium' ? 'M' : 'N' }}
                  </span>
                </div>
                
                <!-- Expanded Subtasks inside Gantt left pane -->
                <div v-if="expandedGanttTasks[task.id] && getSubtaskStats(task).total > 0" class="mt-2 pl-5 space-y-1.5 text-[10px] select-none text-left border-l border-brand/20 dark:border-dark-brand/20 ml-2">
                  <div v-for="sub1 in task.frontmatter.subtasks" :key="sub1.id" class="space-y-0.5">
                    <div class="flex items-center gap-1.5">
                      <input type="checkbox" :checked="sub1.done" disabled class="rounded text-brand h-3 w-3">
                      <span :class="[sub1.done ? 'line-through text-gray-400 dark:text-gray-550' : 'text-gray-700 dark:text-gray-300 font-bold']" class="truncate">{{ sub1.title }}</span>
                    </div>
                    <!-- Level 2 -->
                    <div v-if="sub1.subtasks && sub1.subtasks.length > 0" class="pl-4.5 space-y-0.5 border-l border-gray-200 dark:border-teal-950/60 ml-1.5">
                      <div v-for="sub2 in sub1.subtasks" :key="sub2.id" class="flex items-center gap-1.5">
                        <input type="checkbox" :checked="sub2.done" disabled class="rounded text-brand h-2.5 w-2.5">
                        <span :class="[sub2.done ? 'line-through text-gray-400 dark:text-gray-550' : 'text-gray-600 dark:text-gray-350']" class="truncate">{{ sub2.title }}</span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <div class="flex-grow flex relative py-3 bg-gray-50/20 dark:bg-black/10">
                <!-- Underlay Grid lines -->
                <div class="absolute inset-0 flex pointer-events-none">
                  <div 
                    v-for="day in timelineDays" 
                    :key="'grid-' + day.getTime()"
                    :class="[day.getDate() === todayDate.getDate() && day.getMonth() === todayDate.getMonth() ? 'bg-brand/5 dark:bg-dark-brand/5' : '']"
                    class="flex-1 border-r border-gray-150/40 dark:border-teal-950/20 shrink-0 h-full"
                  ></div>
                </div>
                
                <!-- Timeline bar -->
                <div 
                  class="absolute h-6 top-3 rounded-md shadow-xs flex items-center px-2 select-none border"
                  :class="[
                    task.frontmatter.status === 'todo' ? 'bg-amber-500/80 text-white border-amber-600' :
                    task.frontmatter.status === 'in-progress' ? 'bg-brand/80 dark:bg-dark-brand/80 text-white dark:text-black border-brand dark:border-dark-brand' :
                    'bg-emerald-500/85 text-white border-emerald-600'
                  ]"
                  :style="getTaskGanttSpan(task)"
                >
                  <span class="text-[9px] font-bold truncate tracking-wide flex items-center gap-1">
                    <span>{{ task.frontmatter.status === 'todo' ? 'OFFEN' : task.frontmatter.status === 'in-progress' ? 'BEARBEITUNG' : 'ERLEDIGT' }}</span>
                    <span v-if="task.frontmatter.planned_hours > 0 || task.frontmatter.spent_hours > 0" class="opacity-90 font-mono">
                      ({{ formatHoursShort(task.frontmatter.spent_hours) }}{{ task.frontmatter.planned_hours > 0 ? '/' + formatHoursShort(task.frontmatter.planned_hours) : '' }})
                    </span>
                  </span>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>

      <!-- ARCHIVE VIEW SUB-VIEW -->
      <div v-if="workspaceView === 'archive'" class="bg-white dark:bg-dark-surface border border-gray-200 dark:border-teal-950 rounded-2xl p-6 shadow-xs flex-grow flex flex-col min-w-0 select-none">
        <div class="flex items-center justify-between mb-6 flex-shrink-0">
          <div>
            <h3 class="text-base font-extrabold text-gray-900 dark:text-white">Projekt-Archiv</h3>
            <p class="text-xs text-gray-500 mt-0.5">Hier finden Sie alle archivierten Aufgaben dieses Projekts.</p>
          </div>
          
          <button 
            @click="loadArchivedTasks"
            class="text-[10px] bg-gray-150 dark:bg-black hover:bg-gray-200 dark:hover:bg-teal-955 text-gray-700 dark:text-gray-300 border border-gray-205 dark:border-teal-955 px-2.5 py-1.5 rounded-lg font-bold cursor-pointer"
          >
            Aktualisieren
          </button>
        </div>

        <div v-if="isLoadingArchived" class="py-12 text-center text-gray-400">
          Lade Archiv-Aufgaben...
        </div>

        <div v-else-if="archivedTasks.length === 0" class="py-12 text-center text-gray-400">
          Keine archivierten Aufgaben in diesem Projekt.
        </div>

        <div v-else class="overflow-x-auto min-w-0 flex-grow">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="border-b border-gray-200 dark:border-teal-950 text-gray-400 select-none font-bold">
                <th class="py-3 px-2">Titel</th>
                <th class="py-3 px-2">Erledigt am</th>
                <th class="py-3 px-2">Erfasste Stunden</th>
                <th class="py-3 px-2">Priorität</th>
                <th class="py-3 px-2">Verantwortlich</th>
                <th class="py-3 px-2 text-right">Aktionen</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-teal-955/40">
              <tr 
                v-for="task in archivedTasks" 
                :key="task.id"
                @click="emit('openEditTaskModal', task)"
                class="hover:bg-gray-50/50 dark:hover:bg-black/35 cursor-pointer transition-all border-b border-gray-100 dark:border-teal-950/40"
              >
                <td class="py-4 px-2 font-bold text-gray-800 dark:text-gray-200">{{ task.frontmatter.title }}</td>
                <td class="py-4 px-2 text-gray-500 font-medium">{{ formatDateGerman(task.frontmatter.due_date) || '-' }}</td>
                <td class="py-4 px-2 text-gray-550 font-semibold">{{ formatHoursShort(task.frontmatter.spent_hours) }}</td>
                <td class="py-4 px-2 capitalize">
                  <span 
                    :class="[
                      task.frontmatter.priority === 'high' ? 'bg-red-50 text-red-700 dark:bg-red-955/20 dark:text-red-300' :
                      task.frontmatter.priority === 'medium' ? 'bg-amber-50 text-amber-700 dark:bg-amber-955/20 dark:text-amber-350' :
                      'bg-emerald-55/15 text-emerald-700 dark:bg-emerald-955/20 dark:text-emerald-300'
                    ]"
                    class="px-2 py-0.5 rounded font-bold text-[10px]"
                  >
                    {{ task.frontmatter.priority }}
                  </span>
                </td>
                <td class="py-4 px-2 font-semibold text-gray-650 dark:text-gray-300">
                  <span v-if="task.frontmatter.assignee_user">👤 {{ getUserName(task.frontmatter.assignee_user) }}</span>
                  <span v-else-if="task.frontmatter.assignee_team">👥 {{ props.teams.find(t=>t.id===task.frontmatter.assignee_team)?.name || task.frontmatter.assignee_team }}</span>
                  <span v-else class="text-gray-400 font-normal">Niemand</span>
                </td>
                <td class="py-4 px-2 text-right" @click.stop>
                  <button 
                    @click="emit('openEditTaskModal', task)"
                    class="text-xs text-brand dark:text-dark-brand hover:underline font-bold cursor-pointer"
                  >
                    Ansehen
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

    <!-- PROJECT INFO VIEW -->
      <div v-if="workspaceView === 'info'" class="bg-white dark:bg-dark-surface border border-gray-200 dark:border-teal-955 rounded-2xl p-6 shadow-xs flex-grow flex flex-col min-w-0 select-none">
        
        <!-- Loading State -->
        <div v-if="isLoadingProjectDetails" class="py-12 text-center text-gray-400">
          Lade Projektdetails...
        </div>

        <div v-else class="flex flex-col xl:flex-row gap-6 flex-grow overflow-y-auto select-text">
          <!-- Left Column: Stammdaten & Doku/Wiki -->
          <div class="flex-grow flex flex-col gap-6 lg:min-w-[500px]">
            
            <!-- Stammdaten-Karte (Edit/View) -->
            <div class="bg-gray-50/50 dark:bg-black/20 border border-gray-150 dark:border-teal-950/40 rounded-xl p-5 shadow-xs">
              <div class="flex items-center justify-between mb-4 pb-2 border-b border-gray-200/50 dark:border-teal-950/30">
                <h4 class="font-extrabold text-sm text-gray-900 dark:text-white flex items-center gap-2">
                  <FileText class="h-4 w-4 text-brand dark:text-dark-brand" /> Stammdaten & Details
                </h4>
                <div class="flex items-center gap-2">
                  <button 
                    v-if="isAdmin && !isEditingProjectDetails"
                    @click="emit('archiveProject', selectedProject)"
                    class="text-[10px] bg-red-50 hover:bg-red-100 dark:bg-red-955/20 dark:hover:bg-red-950/40 text-red-600 dark:text-red-400 border border-red-200 dark:border-red-900/50 px-2.5 py-1.5 rounded-lg font-bold flex items-center gap-1 cursor-pointer transition-colors"
                  >
                    <Archive class="h-3 w-3" /> Projekt archivieren
                  </button>
                  <button 
                    v-if="!isViewer && !isEditingProjectDetails" 
                    @click="isEditingProjectDetails = true"
                    class="text-[10px] bg-brand dark:bg-dark-brand hover:bg-brand-hover dark:hover:bg-dark-brand-hover text-white dark:text-black px-2.5 py-1.5 rounded-lg font-bold flex items-center gap-1 cursor-pointer transition-colors"
                  >
                    <Edit class="h-3 w-3" /> Bearbeiten
                  </button>
                </div>
              </div>

              <!-- View Modus -->
              <div v-if="!isEditingProjectDetails" class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div>
                  <span class="text-gray-400 block mb-0.5">Repository URL:</span>
                  <div class="flex items-center gap-1.5">
                    <span v-if="projectDetails.frontmatter.repository_url" class="font-mono text-gray-800 dark:text-gray-200 truncate max-w-[200px] md:max-w-xs">
                      {{ projectDetails.frontmatter.repository_url }}
                    </span>
                    <span v-else class="text-gray-450 italic">Nicht hinterlegt</span>
                    
                    <button 
                      v-if="projectDetails.frontmatter.repository_url" 
                      @click="copyToClipboard(projectDetails.frontmatter.repository_url, 'repo')"
                      class="text-gray-400 hover:text-brand dark:hover:text-dark-brand p-1 rounded-sm cursor-pointer transition-colors"
                      title="Kopieren"
                    >
                      <Copy class="h-3.5 w-3.5" />
                    </button>
                    <a 
                      v-if="projectDetails.frontmatter.repository_url && projectDetails.frontmatter.repository_url.startsWith('http')" 
                      :href="projectDetails.frontmatter.repository_url" 
                      target="_blank" 
                      rel="noopener noreferrer"
                      class="text-gray-400 hover:text-brand dark:hover:text-dark-brand p-1 rounded-sm cursor-pointer transition-colors"
                      title="Öffnen"
                    >
                      <ExternalLink class="h-3.5 w-3.5" />
                    </a>
                    <span v-if="copiedId === 'repo'" class="text-[9px] text-emerald-600 dark:text-emerald-450 font-bold">Kopiert!</span>
                  </div>
                </div>

                <div>
                  <span class="text-gray-400 block mb-0.5">Tech Stack:</span>
                  <div class="flex flex-wrap gap-1.5 mt-0.5">
                    <span 
                      v-for="tech in (projectDetails.frontmatter.tech_stack ? projectDetails.frontmatter.tech_stack.split(',').map(s=>s.trim()) : [])" 
                      :key="tech"
                      class="bg-brand/10 dark:bg-dark-brand/10 text-brand dark:text-dark-brand font-mono font-bold px-2 py-0.5 rounded text-[10px] border border-brand/20 dark:border-dark-brand/20"
                    >
                      {{ tech }}
                    </span>
                    <span v-if="!projectDetails.frontmatter.tech_stack" class="text-gray-450 italic">Nicht hinterlegt</span>
                  </div>
                </div>

                <div class="md:col-span-2">
                  <span class="text-gray-400 block mb-0.5">Ansprechpartner:</span>
                  <div class="flex items-center gap-1.5">
                    <span v-if="projectDetails.frontmatter.contact_person" class="font-semibold text-gray-800 dark:text-gray-200">
                      {{ projectDetails.frontmatter.contact_person }}
                    </span>
                    <span v-else class="text-gray-450 italic">Keine Kontaktperson hinterlegt</span>
                    
                    <a 
                      v-if="projectDetails.frontmatter.contact_person && projectDetails.frontmatter.contact_person.includes('@')"
                      :href="`mailto:${projectDetails.frontmatter.contact_person.match(/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/)?.[0] || ''}`"
                      class="text-gray-400 hover:text-brand dark:hover:text-dark-brand p-1 rounded-sm cursor-pointer transition-colors"
                      title="E-Mail schreiben"
                    >
                      ✉️
                    </a>
                  </div>
                </div>
              </div>

              <!-- Edit Modus -->
              <div v-else class="space-y-3.5 text-xs">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label class="block text-gray-700 dark:text-gray-300 font-bold mb-1">Repository URL</label>
                    <input 
                      v-model="projectDetails.frontmatter.repository_url" 
                      type="text" 
                      placeholder="https://github.com/user/repo"
                      class="w-full bg-white dark:bg-black border border-gray-350 dark:border-teal-950 rounded-lg px-2.5 py-1.5 focus:ring-1 focus:ring-brand dark:focus:ring-dark-brand focus:outline-hidden"
                    />
                  </div>
                  <div>
                    <label class="block text-gray-700 dark:text-gray-300 font-bold mb-1">Tech Stack (kommagetrennt)</label>
                    <input 
                      v-model="projectDetails.frontmatter.tech_stack" 
                      type="text" 
                      placeholder="Vue 3, Tailwind, PHP"
                      class="w-full bg-white dark:bg-black border border-gray-350 dark:border-teal-950 rounded-lg px-2.5 py-1.5 focus:ring-1 focus:ring-brand dark:focus:ring-dark-brand focus:outline-hidden"
                    />
                  </div>
                  <div class="md:col-span-2">
                    <label class="block text-gray-700 dark:text-gray-300 font-bold mb-1">Ansprechpartner / Kontaktperson</label>
                    <input 
                      v-model="projectDetails.frontmatter.contact_person" 
                      type="text" 
                      placeholder="Name (email@beispiel.de)"
                      class="w-full bg-white dark:bg-black border border-gray-350 dark:border-teal-955 rounded-lg px-2.5 py-1.5 focus:ring-1 focus:ring-brand dark:focus:ring-dark-brand focus:outline-hidden"
                    />
                  </div>
                </div>
              </div>
            </div>

            <!-- Dokumentation / Wiki-Karte -->
            <div class="flex-grow bg-gray-50/50 dark:bg-black/20 border border-gray-150 dark:border-teal-955 rounded-xl p-5 flex flex-col min-h-[400px]">
              
              <!-- Header mit Aktionen -->
              <div class="flex items-center justify-between mb-4 pb-2 border-b border-gray-200/50 dark:border-teal-955/30 flex-shrink-0">
                <h4 class="font-extrabold text-sm text-gray-900 dark:text-white flex items-center gap-2">
                  📖 Wiki: <span class="text-brand dark:text-dark-brand font-mono">{{ currentWikiPageName }}</span>
                </h4>
                
                <div v-if="!isViewer" class="flex gap-2">
                  <!-- Neue Seite anlegen -->
                  <button 
                    v-if="!isEditingWiki"
                    @click="createWikiPage"
                    class="text-[10px] bg-gray-150 dark:bg-black hover:bg-gray-200 dark:hover:bg-teal-955 text-gray-700 dark:text-gray-300 px-2.5 py-1.5 rounded-lg font-bold flex items-center gap-1 cursor-pointer border border-gray-205 dark:border-teal-955"
                    title="Wiki-Seite hinzufügen"
                  >
                    <Plus class="h-3 w-3" /> Seite+
                  </button>

                  <!-- Aktuelle Seite löschen (nicht für Home) -->
                  <button 
                    v-if="!isEditingWiki && currentWikiPageName !== 'Home'"
                    @click="deleteWikiPage(currentWikiPageName)"
                    class="text-[10px] bg-red-50 dark:bg-red-955/20 hover:bg-red-100 dark:hover:bg-red-955/40 text-red-700 dark:text-red-300 px-2.5 py-1.5 rounded-lg font-bold flex items-center gap-1 cursor-pointer border border-red-200/40"
                    title="Wiki-Seite löschen"
                  >
                    <Trash2 class="h-3 w-3" /> Löschen
                  </button>

                  <!-- Seite bearbeiten -->
                  <button 
                    v-if="!isEditingWiki" 
                    @click="isEditingWiki = true"
                    class="text-[10px] bg-brand dark:bg-dark-brand hover:bg-brand-hover dark:hover:bg-dark-brand-hover text-white dark:text-black px-2.5 py-1.5 rounded-lg font-bold flex items-center gap-1 cursor-pointer transition-colors"
                  >
                    <Edit class="h-3 w-3" /> Bearbeiten
                  </button>
                </div>
              </div>

              <!-- Content Area (Zweigeteilt) -->
              <div class="flex-grow flex flex-col md:flex-row gap-5 min-h-0">
                
                <!-- Links: Seitenleiste für Navigation -->
                <div class="w-full md:w-44 flex-shrink-0 bg-white/40 dark:bg-black/10 rounded-xl p-3 border border-gray-150 dark:border-teal-955/40 flex flex-col gap-1 max-h-[300px] md:max-h-[450px] overflow-y-auto select-none">
                  <span class="text-[9px] font-extrabold uppercase tracking-wider text-gray-400 block mb-2 px-1.5">Seiten</span>
                  <button 
                    v-for="page in wikiPages" 
                    :key="page"
                    @click="!isEditingWiki ? loadWikiPage(page) : alert('Bitte speichern oder brechen Sie das Bearbeiten zuerst ab.')"
                    :class="[
                      currentWikiPageName === page 
                        ? 'bg-brand/10 dark:bg-dark-brand/15 text-brand dark:text-dark-brand font-bold border border-brand/20 dark:border-dark-brand/25' 
                        : 'text-gray-600 dark:text-gray-400 hover:bg-gray-100/50 dark:hover:bg-black/20 border border-transparent'
                    ]"
                    class="text-left px-2 py-1.5 rounded-lg text-xs truncate cursor-pointer transition-all"
                  >
                    📄 {{ page }}
                  </button>
                </div>

                <!-- Rechts: Text-Viewer / Text-Editor -->
                <div class="flex-grow flex flex-col min-w-0">
                  <!-- View Modus -->
                  <div 
                    v-if="!isEditingWiki" 
                    v-html="renderMarkdown(wikiPageContent)"
                    class="text-xs text-gray-800 dark:text-gray-200 leading-relaxed overflow-y-auto max-h-[450px] select-text"
                  ></div>

                  <!-- Edit Modus -->
                  <div v-else class="flex-grow flex flex-col gap-3 h-full">
                    <textarea 
                      v-model="wikiPageContent" 
                      rows="14"
                      class="flex-grow w-full bg-white dark:bg-black border border-gray-350 dark:border-teal-955 rounded-lg px-3 py-2 text-xs font-mono focus:ring-1 focus:ring-brand dark:focus:ring-dark-brand focus:outline-hidden min-h-[250px]"
                    ></textarea>
                    
                    <div class="flex justify-end gap-2.5 mt-2 flex-shrink-0">
                      <button 
                        @click="isEditingWiki = false; loadWikiPage(currentWikiPageName);" 
                        class="bg-gray-150 dark:bg-black hover:bg-gray-200 dark:hover:bg-teal-955 text-gray-700 dark:text-gray-300 border border-gray-205 dark:border-teal-955 px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer"
                      >
                        Abbrechen
                      </button>
                      <button 
                        @click="saveWikiPage" 
                        class="bg-brand dark:bg-dark-brand hover:bg-brand-hover dark:hover:bg-dark-brand-hover text-white dark:text-black px-4 py-1.5 rounded-lg text-xs font-bold flex items-center gap-1 cursor-pointer transition-colors"
                      >
                        <Save class="h-3.5 w-3.5" /> Speichern
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Project Zeitprotokoll / Work Log -->
            <div class="bg-gray-50/50 dark:bg-black/20 border border-gray-150 dark:border-teal-950/40 rounded-xl p-5 shadow-xs flex flex-col min-h-[250px]">
              <div class="flex items-center justify-between mb-4 pb-2 border-b border-gray-200/50 dark:border-teal-950/30">
                <h4 class="font-extrabold text-sm text-gray-900 dark:text-white flex items-center gap-2">
                  ⏱️ Projekt-Zeitprotokoll
                </h4>
                <span class="text-xs text-gray-400 font-bold tabular-nums">
                  Gesamt: {{ (() => { const tot = projectWorkLog.reduce((s, e) => s + Number(e.hours || 0), 0); const m=Math.round(tot*60); const h=Math.floor(m/60); const mn=m%65; return h > 0 ? h + 'h ' + (mn > 0 ? mn + 'm' : '') : mn + 'm' })() }}
                </span>
              </div>
              <div v-if="isLoadingProjectWorkLog" class="text-center py-8 text-xs text-gray-400">
                Lade Zeitprotokoll...
              </div>
              <div v-else-if="!projectWorkLog.length" class="text-center py-8 text-xs text-gray-400 italic">
                Keine Zeiteinträge erfasst.
              </div>
              <div v-else class="space-y-2 overflow-y-auto max-h-60 pr-1 flex-grow">
                <div v-for="entry in projectWorkLog" :key="entry.id"
                     class="flex items-start gap-2.5 py-2 border-b border-gray-100 dark:border-teal-950/20 last:border-b-0 text-xs">
                  <!-- Avatar -->
                  <div class="flex-shrink-0 w-6 h-6 rounded-full bg-brand/10 dark:bg-dark-brand/10 text-brand dark:text-dark-brand flex items-center justify-center text-[10px] font-bold select-none">
                    {{ getUserName(entry.user_id).split(' ').map(n=>n[0]).join('').toUpperCase().slice(0,2) }}
                  </div>
                  <div class="flex-grow min-w-0">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                      <span class="font-semibold text-gray-800 dark:text-gray-200">{{ getUserName(entry.user_id) }}</span>
                      <span class="text-[10px] text-gray-400">
                        {{ new Date(entry.created_at || entry.date).toLocaleString('de-DE', {day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'}) }}
                      </span>
                    </div>
                    <div class="flex items-baseline gap-1.5 flex-wrap mt-0.5">
                      <span class="text-[10px] font-mono text-gray-400">{{ entry.task_id }}</span>
                      <span v-if="entry.description" class="text-[11px] text-gray-500 italic">„{{ entry.description }}"</span>
                    </div>
                  </div>
                  <span class="flex-shrink-0 px-2 py-0.5 bg-brand/5 dark:bg-dark-brand/10 text-brand dark:text-dark-brand rounded font-bold tabular-nums">
                    {{ (() => { const m=Math.round(Number(entry.hours||0)*60); const h=Math.floor(m/60); const mn=m%60; return h>0&&mn>0?h+'h '+mn+'m':h>0?h+'h':mn+'m' })() }}
                  </span>
                </div>
              </div>
            </div>

          </div>

          <!-- Right Column: Zugangsdaten (Credentials) - rollengeschützt -->
          <div v-if="props.currentUser?.role !== 'viewer'" class="w-full xl:w-96 shrink-0 bg-gray-50/50 dark:bg-black/20 border border-gray-150 dark:border-teal-950/40 rounded-xl p-5 flex flex-col gap-4">
            <div class="pb-2 border-b border-gray-200/50 dark:border-teal-950/30">
              <h4 class="font-extrabold text-sm text-gray-900 dark:text-white flex items-center gap-2">
                <Lock class="h-4 w-4 text-brand dark:text-dark-brand" /> Zugangsdaten & Server-Logins
              </h4>
            </div>

            <!-- Liste der Zugangsdaten -->
            <div class="flex-grow overflow-y-auto space-y-3.5 max-h-[400px]">
              <div 
                v-for="cred in projectDetails.credentials" 
                :key="cred.id"
                class="bg-white dark:bg-dark-surface/50 border border-gray-200 dark:border-teal-955/65 rounded-xl p-4 space-y-2 relative shadow-2xs"
              >
                <!-- Lösch-Button für Admins/User -->
                <button 
                  @click="removeCredential(cred.id)"
                  class="absolute top-3.5 right-3.5 text-gray-400 hover:text-red-500 cursor-pointer transition-colors"
                  title="Löschen"
                >
                  <Trash2 class="h-3.5 w-3.5" />
                </button>

                <!-- Details -->
                <div class="pr-6">
                  <span class="font-extrabold text-xs text-gray-900 dark:text-white block truncate">{{ cred.environment }}</span>
                  <div class="flex items-center gap-1 mt-0.5">
                    <span v-if="cred.url" class="text-[10px] text-gray-450 truncate max-w-[200px]">{{ cred.url }}</span>
                    <a 
                      v-if="cred.url && cred.url.startsWith('http')" 
                      :href="cred.url" 
                      target="_blank" 
                      rel="noopener noreferrer"
                      class="text-gray-400 hover:text-brand dark:hover:text-dark-brand"
                    >
                      <ExternalLink class="h-2.5 w-2.5" />
                    </a>
                  </div>
                </div>

                <div class="space-y-1 pt-1.5 border-t border-gray-100 dark:border-teal-950/30 text-xs">
                  <!-- Username -->
                  <div v-if="cred.username" class="flex justify-between items-center gap-2">
                    <span class="text-gray-400 text-[10px]">User:</span>
                    <div class="flex items-center gap-1.5">
                      <span class="font-mono text-gray-800 dark:text-gray-200 font-semibold">{{ cred.username }}</span>
                      <button 
                        @click="copyToClipboard(cred.username, cred.id + '_user')"
                        class="text-gray-400 hover:text-brand dark:hover:text-dark-brand cursor-pointer"
                        title="Kopieren"
                      >
                        <Copy class="h-3 w-3" />
                      </button>
                      <span v-if="copiedId === cred.id + '_user'" class="text-[8px] text-emerald-500 font-bold">Kopiert</span>
                    </div>
                  </div>

                  <!-- Passwort -->
                  <div v-if="cred.password" class="flex justify-between items-center gap-2">
                    <span class="text-gray-400 text-[10px]">Passwort:</span>
                    <div class="flex items-center gap-1.5">
                      <span class="font-mono text-gray-800 dark:text-gray-200 font-semibold">
                        {{ visiblePasswords[cred.id] ? cred.password : '••••••••' }}
                      </span>
                      <button 
                        @click="togglePasswordVisibility(cred.id)"
                        class="text-gray-400 hover:text-brand dark:hover:text-dark-brand cursor-pointer"
                        title="Anzeigen"
                      >
                        <Eye v-if="!visiblePasswords[cred.id]" class="h-3 w-3" />
                        <EyeOff v-else class="h-3 w-3" />
                      </button>
                      <button 
                        @click="copyToClipboard(cred.password, cred.id + '_pw')"
                        class="text-gray-400 hover:text-brand dark:hover:text-dark-brand cursor-pointer"
                        title="Kopieren"
                      >
                        <Copy class="h-3 w-3" />
                      </button>
                      <span v-if="copiedId === cred.id + '_pw'" class="text-[8px] text-emerald-500 font-bold">Kopiert</span>
                    </div>
                  </div>

                  <!-- Notizen -->
                  <div v-if="cred.notes" class="mt-1.5 bg-gray-50 dark:bg-black/35 rounded-lg p-2 text-[10px] text-gray-600 dark:text-gray-450 border border-gray-150 dark:border-teal-950/20 leading-relaxed italic">
                    {{ cred.notes }}
                  </div>
                </div>
              </div>

              <!-- Fallback -->
              <div v-if="!projectDetails.credentials || projectDetails.credentials.length === 0" class="text-center py-6 text-gray-400 dark:text-gray-500 text-xs italic">
                Keine Zugangsdaten erfasst.
              </div>
            </div>

            <!-- Formular zum Hinzufügen eines Credentials -->
            <div class="bg-gray-100/50 dark:bg-black/40 border border-gray-150 dark:border-teal-950/40 rounded-xl p-4.5 space-y-3">
              <span class="font-extrabold text-[11px] uppercase tracking-wider text-gray-500 dark:text-gray-400 block mb-1">Neuen Zugang hinzufügen</span>
              
              <div class="space-y-2.5 text-xs">
                <div>
                  <input 
                    v-model="newCredential.environment" 
                    type="text" 
                    placeholder="Umgebung/Dienst (z.B. FTP, Staging DB)*"
                    class="w-full bg-white dark:bg-black border border-gray-350 dark:border-teal-950 rounded-lg px-2.5 py-1.5 focus:ring-1 focus:ring-brand dark:focus:ring-dark-brand focus:outline-hidden"
                  />
                </div>
                <div>
                  <input 
                    v-model="newCredential.url" 
                    type="text" 
                    placeholder="Host/URL (z.B. dev.server.de)"
                    class="w-full bg-white dark:bg-black border border-gray-350 dark:border-teal-950 rounded-lg px-2.5 py-1.5 focus:ring-1 focus:ring-brand dark:focus:ring-dark-brand focus:outline-hidden"
                  />
                </div>
                <div>
                  <input 
                    v-model="newCredential.username" 
                    type="text" 
                    placeholder="Benutzername"
                    class="w-full bg-white dark:bg-black border border-gray-350 dark:border-teal-950 rounded-lg px-2.5 py-1.5 focus:ring-1 focus:ring-brand dark:focus:ring-dark-brand focus:outline-hidden"
                  />
                </div>
                <div>
                  <input 
                    v-model="newCredential.password" 
                    type="password" 
                    placeholder="Passwort"
                    class="w-full bg-white dark:bg-black border border-gray-350 dark:border-teal-950 rounded-lg px-2.5 py-1.5 focus:ring-1 focus:ring-brand dark:focus:ring-dark-brand focus:outline-hidden"
                  />
                </div>
                <div>
                  <textarea 
                    v-model="newCredential.notes" 
                    rows="2"
                    placeholder="Zusätzliche Notizen (z.B. Port, SSH Key)"
                    class="w-full bg-white dark:bg-black border border-gray-350 dark:border-teal-950 rounded-lg px-2.5 py-1.5 focus:ring-1 focus:ring-brand dark:focus:ring-dark-brand focus:outline-hidden"
                  ></textarea>
                </div>
                
                <button 
                  @click="addCredential"
                  class="w-full bg-brand dark:bg-dark-brand hover:bg-brand-hover dark:hover:bg-dark-brand-hover text-white dark:text-black py-2 rounded-lg font-bold text-xs flex items-center justify-center gap-1.5 cursor-pointer transition-colors shadow-2xs"
                >
                  <Plus class="h-3.5 w-3.5" /> Zugang speichern
                </button>
              </div>
            </div>

          </div>
        </div>

      </div>
    </main>

    <!-- RIGHT SIDEBAR: Project Comments Panel -->
    <aside 
      v-if="showCommentsSidebar && selectedProject !== 'All'" 
      class="w-full md:w-80 bg-white dark:bg-dark-surface border-l border-gray-200 dark:border-teal-950 p-6 flex-shrink-0 md:sticky md:top-[73px] md:h-[calc(100vh-73px)] overflow-hidden flex flex-col shadow-2xl"
    >
      <header class="flex items-center justify-between pb-3.5 border-b border-gray-200 dark:border-teal-950/70 mb-4 flex-shrink-0">
        <h3 class="font-bold text-sm text-gray-900 dark:text-white flex items-center gap-2">
          <MessageSquare class="h-4.5 w-4.5 text-brand dark:text-dark-brand" /> Projekt-Feed
        </h3>
        <button @click="showCommentsSidebar = false" class="text-gray-400 hover:text-gray-600">✕</button>
      </header>

      <!-- Comments scroll area -->
      <div class="flex-grow overflow-y-auto space-y-4 pr-1 mb-4">
        <div v-if="comments.length === 0" class="text-center py-12 text-xs text-gray-400">
          Noch keine Kommentare hinterlassen. Verwenden Sie @Name, um jemanden zu taggen!
        </div>
        <div 
          v-else
          v-for="comm in comments" 
          :key="comm.id" 
          class="bg-gray-50 dark:bg-black/40 border border-gray-200 dark:border-teal-950/80 rounded-xl p-3.5 space-y-2 text-xs"
        >
          <div class="flex items-center justify-between">
            <span class="font-bold text-gray-800 dark:text-gray-200">👤 {{ getUserName(comm.author_id) }}</span>
            <span class="text-[9px] text-gray-400">{{ new Date(comm.created_at).toLocaleDateString('de-DE', {hour:'2-digit', minute:'2-digit'}) }}</span>
          </div>
          <p class="text-gray-600 dark:text-gray-300 leading-relaxed break-words">{{ comm.text }}</p>
        </div>
      </div>

      <!-- Add comment block with user tag helper -->
      <footer class="space-y-3 pt-3 border-t border-gray-200 dark:border-teal-950/80 flex-shrink-0">
        <!-- Tag user picker helper -->
        <div class="flex items-center gap-1.5 text-[10px] text-gray-500">
          <UserCheck class="h-3.5 w-3.5 text-brand dark:text-dark-brand" />
          <span>User taggen:</span>
          <select 
            v-model="selectedCommentUser" 
            @change="addMention(selectedCommentUser); selectedCommentUser=''"
            class="bg-transparent border-none text-brand dark:text-dark-brand font-semibold focus:outline-hidden cursor-pointer"
          >
            <option value="">Auswählen...</option>
            <option v-for="user in users" :key="user.id" :value="user.id">{{ user.name }}</option>
          </select>
        </div>

        <div class="flex gap-2">
          <textarea 
            v-model="newCommentText"
            rows="2"
            placeholder="Schreiben Sie einen Kommentar..."
            class="w-full border border-gray-300 dark:border-teal-950 bg-transparent rounded-lg px-2.5 py-1.5 text-xs focus:ring-1 focus:ring-brand dark:focus:ring-dark-brand focus:outline-hidden"
          ></textarea>
        </div>
        
        <button 
          @click="postComment" 
          class="w-full bg-brand dark:bg-dark-brand hover:bg-brand-hover dark:hover:bg-dark-brand-hover text-white dark:text-black py-2 rounded-lg text-xs font-bold transition-colors cursor-pointer"
        >
          Absenden
        </button>
      </footer>
    </aside>

    <!-- Floating Bulk Edit Action Bar -->
    <div 
      v-if="selectedTaskIds.length > 0 && !isViewer"
      class="fixed bottom-6 left-1/2 transform -translate-x-1/2 bg-white/95 dark:bg-dark-surface/95 backdrop-blur-md border-2 border-brand/50 dark:border-dark-brand/50 rounded-2xl px-6 py-4 flex items-center justify-between gap-6 shadow-2xl z-40 select-none text-xs text-gray-805 dark:text-gray-250 w-full max-w-3xl"
    >
      <div class="flex items-center gap-2 shrink-0">
        <span class="font-bold text-brand dark:text-dark-brand bg-brand/10 dark:bg-dark-brand/10 px-2.5 py-1 rounded-lg text-sm font-mono border border-brand/20 dark:border-dark-brand/25">{{ selectedTaskIds.length }}</span>
        <span class="font-bold text-gray-700 dark:text-gray-200">ausgewählt</span>
      </div>

      <!-- Quick Action Fields (Unified & Redesigned) -->
      <div class="flex items-center gap-3 flex-grow justify-center">
        <!-- Main Action Selector -->
        <select 
          v-model="bulkActionType"
          class="bg-gray-100 dark:bg-black border border-gray-205 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer"
        >
          <option value="">Aktion wählen...</option>
          <option value="move">📦 In Projekt verschieben</option>
          <option value="copy">📋 In Projekt kopieren</option>
          <option value="status">⚙️ Status ändern</option>
          <option value="priority">⚡ Priorität ändern</option>
          <option value="assignee">👤 Verantwortlichen ändern</option>
          <option value="due_date">📅 Fälligkeit ändern</option>
          <option value="planned_hours">⏳ Planstunden ändern</option>
          <option v-if="isAdmin" value="archive">🗄️ Erledigte archivieren</option>
        </select>

        <!-- Secondary inputs (dynamic) -->
        <div class="flex items-center gap-1.5">
          <!-- Move/Copy project selector -->
          <select 
            v-if="bulkActionType === 'move' || bulkActionType === 'copy'"
            v-model="bulkActionProject"
            class="bg-gray-100 dark:bg-black border border-gray-205 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer max-w-[160px]"
          >
            <option value="" disabled>Projekt wählen...</option>
            <option v-for="proj in projects.filter(p => p !== 'All')" :key="proj" :value="proj">{{ proj }}</option>
          </select>

          <!-- Assignee selector -->
          <select 
            v-if="bulkActionType === 'assignee'"
            v-model="bulkActionAssignee"
            class="bg-gray-100 dark:bg-black border border-gray-205 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer max-w-[150px]"
          >
            <option value="" disabled>Zuweisen an...</option>
            <option value="none">👤 Niemand</option>
            <optgroup label="Mitarbeiter">
              <option v-for="u in users" :key="u.id" :value="'user:' + u.id">👤 {{ u.name }}</option>
            </optgroup>
            <optgroup label="Teams">
              <option v-for="t in teams" :key="t.id" :value="'team:' + t.id">👥 {{ t.name }}</option>
            </optgroup>
          </select>

          <!-- Status selector -->
          <select 
            v-if="bulkActionType === 'status'"
            v-model="bulkActionStatus"
            class="bg-gray-100 dark:bg-black border border-gray-205 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer"
          >
            <option value="todo">Zu Tun</option>
            <option value="in-progress">In Bearbeitung</option>
            <option value="done">Erledigt</option>
          </select>

          <!-- Priority selector -->
          <select 
            v-if="bulkActionType === 'priority'"
            v-model="bulkActionPriority"
            class="bg-gray-100 dark:bg-black border border-gray-205 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer"
          >
            <option value="low">Niedrig</option>
            <option value="medium">Mittel</option>
            <option value="high">Hoch</option>
          </select>

          <!-- Due Date input -->
          <input 
            v-if="bulkActionType === 'due_date'"
            type="date"
            v-model="bulkActionDueDate"
            class="bg-gray-100 dark:bg-black border border-gray-205 dark:border-teal-950 rounded-lg px-2 py-1 text-xs text-gray-700 dark:text-gray-350 font-semibold focus:outline-hidden cursor-pointer"
          >

          <!-- Planned Hours input -->
          <input 
            v-if="bulkActionType === 'planned_hours'"
            type="number"
            step="0.5"
            min="0"
            v-model.number="bulkActionPlannedHours"
            placeholder="Std."
            class="bg-gray-100 dark:bg-black border border-gray-205 dark:border-teal-950 rounded-lg px-2 py-1 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden w-20"
          >
        </div>

        <!-- Action Apply Button -->
        <button 
          v-if="bulkActionType"
          @click="executeBulkAction"
          :disabled="
            ((bulkActionType === 'move' || bulkActionType === 'copy') && !bulkActionProject) ||
            (bulkActionType === 'assignee' && !bulkActionAssignee) ||
            (bulkActionType === 'due_date' && !bulkActionDueDate)
          "
          class="bg-brand hover:bg-brand-hover dark:bg-dark-brand dark:hover:bg-dark-brand-hover text-white dark:text-black font-bold px-4 py-1.5 rounded-lg text-xs transition-all cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed shrink-0"
        >
          {{ 
            bulkActionType === 'move' ? 'Verschieben' : 
            bulkActionType === 'copy' ? 'Kopieren' : 
            bulkActionType === 'archive' ? 'Archivieren' : 
            'Anwenden' 
          }}
        </button>
      </div>

      <!-- Close Selection Button -->
      <button 
        @click="selectedTaskIds = []" 
        class="text-gray-400 hover:text-gray-650 dark:hover:text-gray-200 p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-black transition-colors cursor-pointer shrink-0"
        title="Auswahl aufheben"
      >
        <X class="h-4.5 w-4.5" />
      </button>
    </div>

  </div>
</template>
