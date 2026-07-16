<script setup>
import { ref, onMounted, computed, watch } from 'vue'
import Header from './components/Header.vue'
import Dashboard from './components/Dashboard.vue'
import TodayView from './components/TodayView.vue'
import WorkspaceView from './components/WorkspaceView.vue'
import AdminView from './components/AdminView.vue'
import WorklogView from './components/WorklogView.vue'
import TaskModal from './components/TaskModal.vue'
import ProjectModal from './components/ProjectModal.vue'
import UserModal from './components/UserModal.vue'
import TeamModal from './components/TeamModal.vue'
import Login from './components/Login.vue'
import QuickImportModal from './components/QuickImportModal.vue'

const API_BASE = import.meta.env.VITE_API_BASE || (import.meta.env.DEV ? 'http://localhost:8000/api.php' : '/backend/api.php')

// App Navigation & Theme
const currentTab = ref('dashboard')
const workspaceView = ref('table')
const darkMode = ref(false)
const selectedProject = ref('All')

// Core Data
const projects = ref([])
const tasks = ref([])
const users = ref([])
const teams = ref([])
const notifications = ref([])
const workLog = ref([])

// Authentication Mock State
const currentUser = ref(null)

// Modal states
const showNewTaskModal = ref(false)
const showNewProjectModal = ref(false)
const showQuickImportModal = ref(false)
const isEditing = ref(false)

// Forms
const taskForm = ref({
  id: '',
  title: '',
  project: '100001_Posteingang',
  status: 'todo',
  priority: 'medium',
  due_date: '',
  assignee_user: '',
  assignee_team: '',
  subtasks: [],
  body: '',
  planned_hours: 0,
  spent_hours: 0,
  timer_start: ''
})

const newProjectCustNum = ref('')
const newProjectName = ref('')
const newProjectParent = ref('')

// Admin management states
const showUserForm = ref(false)
const userForm = ref({ id: '', name: '', role: 'user', email: '' })
const showTeamForm = ref(false)
const teamForm = ref({ id: '', name: '', members: [] })

// Today View Settings
const todaySortBy = ref('due_date')
const todayGrouping = ref('none')
const todayHideDone = ref(true)

// Fetch all data
const loadAllData = async () => {
  try {
    // Projects
    const projRes = await fetch(`${API_BASE}?action=list_projects`)
    const projData = await projRes.json()
    if (projData.projects) projects.value = projData.projects

    // Tasks
    const taskRes = await fetch(`${API_BASE}?action=list_tasks`)
    const taskData = await taskRes.json()
    if (taskData.tasks) tasks.value = taskData.tasks

    // Users
    const userRes = await fetch(`${API_BASE}?action=list_users`)
    const userData = await userRes.json()
    if (userData.users) {
      users.value = userData.users
      const stored = localStorage.getItem('currentUser')
      if (stored) {
        const storedUser = JSON.parse(stored)
        const latest = users.value.find(u => u.id === storedUser.id)
        if (latest) {
          currentUser.value = latest
          localStorage.setItem('currentUser', JSON.stringify(latest))
        } else {
          currentUser.value = null
          localStorage.removeItem('currentUser')
        }
      }
    }

    // Teams
    const teamRes = await fetch(`${API_BASE}?action=list_teams`)
    const teamData = await teamRes.json()
    if (teamData.teams) teams.value = teamData.teams

    // Notifications
    await loadNotifications()

    // Work Log
    await loadWorkLog()
  } catch (err) {
    console.error('Failed loading workflow data:', err)
  }
}

// Load notifications
const loadNotifications = async () => {
  if (!currentUser.value) return
  try {
    const res = await fetch(`${API_BASE}?action=get_notifications&user_id=${currentUser.value.id}`)
    const data = await res.json()
    if (data.notifications) {
      notifications.value = data.notifications
    }
  } catch (err) {
    console.error('Failed loading notifications:', err)
  }
}

// Load work log
const loadWorkLog = async () => {
  if (!currentUser.value) return
  try {
    const res = await fetch(`${API_BASE}?action=get_work_log&user_id=${currentUser.value.id}`)
    const data = await res.json()
    if (data.work_log) {
      workLog.value = data.work_log
    }
  } catch (err) {
    console.error('Failed loading work log:', err)
  }
}

// Clear all notifications
const clearNotifications = async () => {
  if (!currentUser.value) return
  try {
    const res = await fetch(`${API_BASE}?action=clear_notifications`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ user_id: currentUser.value.id })
    })
    if (res.ok) {
      await loadNotifications()
    }
  } catch (err) {
    console.error('Failed clearing notifications:', err)
  }
}

const handleNotificationTask = (project, taskId) => {
  const found = tasks.value.find(t => t.id === taskId && t.project === project)
  if (found) {
    currentTab.value = 'workspace'
    selectedProject.value = project
    openEditTaskModal(found)
  } else {
    alert('Aufgabe konnte nicht gefunden werden (eventuell gelöscht oder verschoben).')
  }
}

onMounted(() => {
  loadAllData()
  // Poll for notifications every 10 seconds
  setInterval(loadNotifications, 10000)
})

// Toggle Dark Mode
const toggleDarkMode = () => {
  darkMode.value = !darkMode.value
  if (darkMode.value) {
    document.documentElement.classList.add('dark')
  } else {
    document.documentElement.classList.remove('dark')
  }
}

// User selection change
const selectCurrentUser = (userId) => {
  const selected = users.value.find(u => u.id === userId)
  if (selected) {
    currentUser.value = selected
    loadNotifications()
  }
}

// Computed helper states
const isViewer = computed(() => currentUser.value?.role === 'viewer')
const isAdmin = computed(() => currentUser.value?.role === 'admin')

const totalTasksCount = computed(() => tasks.value.length)
const inProgressTasksCount = computed(() => tasks.value.filter(t => t.frontmatter.status === 'in-progress').length)
const completedTasksCount = computed(() => tasks.value.filter(t => t.frontmatter.status === 'done').length)
const completionRate = computed(() => {
  if (totalTasksCount.value === 0) return 0
  return Math.round((completedTasksCount.value / totalTasksCount.value) * 100)
})

const totalPlannedHours = computed(() => {
  return Number(tasks.value.reduce((sum, t) => sum + Number(t.frontmatter.planned_hours || 0), 0).toFixed(2))
})

const totalSpentHours = computed(() => {
  return Number(tasks.value.reduce((sum, t) => sum + Number(t.frontmatter.spent_hours || 0), 0).toFixed(2))
})

const projectBreakdown = computed(() => {
  return projects.value.map(proj => {
    const projTasks = tasks.value.filter(t => t.project === proj)
    const total = projTasks.length
    const done = projTasks.filter(t => t.frontmatter.status === 'done').length
    const rate = total === 0 ? 0 : Math.round((done / total) * 100)
    const planned = projTasks.reduce((sum, t) => sum + Number(t.frontmatter.planned_hours || 0), 0)
    const spent = projTasks.reduce((sum, t) => sum + Number(t.frontmatter.spent_hours || 0), 0)
    return { 
      name: proj, 
      total, 
      done, 
      rate, 
      planned: Number(planned.toFixed(2)), 
      spent: Number(spent.toFixed(2)) 
    }
  })
})

const highPriorityTasks = computed(() => {
  return tasks.value.filter(t => t.frontmatter.priority === 'high' && t.frontmatter.status !== 'done')
})

const currentUserTeams = computed(() => {
  if (!currentUser.value) return []
  return teams.value.filter(t => t.members.includes(currentUser.value.id))
})

const currentUserTeamIds = computed(() => {
  return currentUserTeams.value.map(t => t.id)
})

// Today tasks computed
const todayTasks = computed(() => {
  if (!currentUser.value) return []
  return tasks.value.filter(task => {
    const assignedToUser = task.frontmatter.assignee_user === currentUser.value.id
    const assignedToTeam = currentUserTeamIds.value.includes(task.frontmatter.assignee_team)
    return assignedToUser || assignedToTeam
  })
})

// Filtered tasks by active workspace folder
const filteredWorkspaceTasks = computed(() => {
  if (selectedProject.value === 'All') return tasks.value
  return tasks.value.filter(t => t.project === selectedProject.value)
})

// Modals triggers
const openNewTaskModal = (project = '100001_Posteingang', status = 'todo') => {
  if (isViewer.value) return
  isEditing.value = false
  taskForm.value = {
    id: '',
    title: '',
    project: project === 'All' ? '100001_Posteingang' : project,
    status: status,
    priority: 'medium',
    due_date: '',
    assignee_user: '',
    assignee_team: '',
    subtasks: [],
    body: '',
    planned_hours: 0,
    spent_hours: 0,
    timer_start: ''
  }
  showNewTaskModal.value = true
}

const openEditTaskModal = (task) => {
  isEditing.value = true
  taskForm.value = {
    id: task.id,
    title: task.frontmatter.title || task.title,
    project: task.project,
    status: task.frontmatter.status,
    priority: task.frontmatter.priority,
    due_date: task.frontmatter.due_date,
    assignee_user: task.frontmatter.assignee_user || '',
    assignee_team: task.frontmatter.assignee_team || '',
    subtasks: task.frontmatter.subtasks ? JSON.parse(JSON.stringify(task.frontmatter.subtasks)) : [],
    body: task.body,
    created_at: task.frontmatter.created_at,
    old_project: task.project,
    planned_hours: task.frontmatter.planned_hours !== undefined ? Number(task.frontmatter.planned_hours) : 0,
    spent_hours: task.frontmatter.spent_hours !== undefined ? Number(task.frontmatter.spent_hours) : 0,
    timer_start: task.frontmatter.timer_start || ''
  }
  showNewTaskModal.value = true
}

// Save task (Create / Edit)
const saveTask = async () => {
  if (isViewer.value) return
  if (taskForm.value.status === 'done' && Number(taskForm.value.spent_hours || 0) === 0) {
    const confirmDone = confirm(
      'Für diese Aufgabe wurden bisher keine Arbeitsstunden erfasst (0h). Möchten Sie die Aufgabe wirklich als erledigt markieren?'
    )
    if (!confirmDone) return
  }
  try {
    const res = await fetch(`${API_BASE}?action=save_task`, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-User-Id': currentUser.value?.id || ''
      },
      body: JSON.stringify({ ...taskForm.value, user_id: currentUser.value?.id })
    })
    
    if (res.ok) {
      showNewTaskModal.value = false
      await loadAllData()
    } else {
      const err = await res.json()
      alert('Error: ' + err.error)
    }
  } catch (err) {
    console.error('Failed saving task:', err)
  }
}

// Drag & drop status move
const moveTaskStatus = async (task, newStatus) => {
  if (isViewer.value) return
  if (newStatus === 'done' && Number(task.frontmatter.spent_hours || 0) === 0) {
    const confirmDone = confirm(
      `Für die Aufgabe "${task.frontmatter.title || task.title}" wurden bisher keine Arbeitsstunden erfasst (0h). Möchten Sie die Aufgabe wirklich als erledigt markieren?`
    )
    if (!confirmDone) return
  }
  try {
    const res = await fetch(`${API_BASE}?action=save_task`, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-User-Id': currentUser.value?.id || ''
      },
      body: JSON.stringify({
        id: task.id,
        title: task.frontmatter.title,
        project: task.project,
        status: newStatus,
        priority: task.frontmatter.priority,
        due_date: task.frontmatter.due_date,
        assignee_user: task.frontmatter.assignee_user,
        assignee_team: task.frontmatter.assignee_team,
        subtasks: task.frontmatter.subtasks,
        body: task.body,
        created_at: task.frontmatter.created_at,
        old_project: task.project
      })
    })
    if (res.ok) {
      await loadAllData()
    }
  } catch (err) {
    console.error('Error shifting status:', err)
  }
}

// Delete task
const deleteTask = async (task) => {
  if (isViewer.value) return
  if (!confirm(`Sind Sie sicher, dass Sie die Aufgabe "${task.title || task.frontmatter?.title}" löschen möchten?`)) return
  
  try {
    const res = await fetch(`${API_BASE}?action=delete_task`, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-User-Id': currentUser.value?.id || ''
      },
      body: JSON.stringify({ id: task.id, project: task.project || task.old_project })
    })

    if (res.ok) {
      showNewTaskModal.value = false
      await loadAllData()
    } else {
      const err = await res.json()
      alert('Error: ' + err.error)
    }
  } catch (err) {
    console.error('Error deleting task:', err)
  }
}

// Archive task
const archiveTask = async (task) => {
  if (isViewer.value) return
  if (!confirm(`Möchten Sie die Aufgabe "${task.title || task.frontmatter?.title}" wirklich archivieren? Sie wird im normalen Arbeitsbereich ausgeblendet.`)) return
  
  try {
    const res = await fetch(`${API_BASE}?action=archive_task`, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-User-Id': currentUser.value?.id || ''
      },
      body: JSON.stringify({ id: task.id, project: task.project || task.old_project })
    })

    if (res.ok) {
      showNewTaskModal.value = false
      await loadAllData()
    } else {
      const err = await res.json()
      alert('Error: ' + err.error)
    }
  } catch (err) {
    console.error('Error archiving task:', err)
  }
}

// Create project folder
const createProject = async () => {
  if (isViewer.value) return
  const name = newProjectName.value.trim()
  const parent = newProjectParent.value
  
  if (!name) {
    alert('Bitte Projektname eingeben.')
    return
  }
  
  let formattedName = ''
  if (parent) {
    formattedName = `${parent}/${name}`
  } else {
    const custNum = newProjectCustNum.value.trim()
    if (!custNum) {
      alert('Bitte Kundennummer (max. 6-stellig) und Projektname eingeben.')
      return
    }
    if (!/^[0-9]{1,6}$/.test(custNum)) {
      alert('Die Kundennummer darf maximal 6 Ziffern enthalten und muss numerisch sein.')
      return
    }
    formattedName = `${custNum}_${name}`
  }
  
  try {
    const res = await fetch(`${API_BASE}?action=create_project`, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-User-Id': currentUser.value?.id || ''
      },
      body: JSON.stringify({ name: formattedName })
    })

    if (res.ok) {
      showNewProjectModal.value = false
      newProjectCustNum.value = ''
      newProjectName.value = ''
      newProjectParent.value = ''
      await loadAllData()
    } else {
      const err = await res.json()
      alert('Fehler: ' + err.error)
    }
  } catch (err) {
    console.error('Error creating project:', err)
  }
}

const archiveProject = async (projectName) => {
  if (!isAdmin.value) return
  if (!confirm(`Möchten Sie das Projekt "${projectName}" wirklich archivieren? Es wird aus der aktiven Liste ausgeblendet.`)) return
  try {
    const res = await fetch(`${API_BASE}?action=archive_project`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-User-Id': currentUser.value?.id || ''
      },
      body: JSON.stringify({ project: projectName })
    })
    if (res.ok) {
      selectedProject.value = 'All'
      await loadAllData()
    } else {
      const err = await res.json()
      alert('Fehler beim Archivieren des Projekts: ' + err.error)
    }
  } catch (err) {
    console.error('Error archiving project:', err)
  }
}

// Users CRUD actions
const startCreateUser = () => {
  userForm.value = { id: '', name: '', role: 'user', email: '', password: '' }
  showUserForm.value = true
}
const startEditUser = (user) => {
  userForm.value = { ...user, password: '' }
  showUserForm.value = true
}
const saveUser = async () => {
  if (!isAdmin.value) return
  try {
    const res = await fetch(`${API_BASE}?action=save_user`, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-User-Id': currentUser.value?.id || ''
      },
      body: JSON.stringify(userForm.value)
    })
    if (res.ok) {
      showUserForm.value = false
      await loadAllData()
    }
  } catch (err) {
    console.error('Error saving user:', err)
  }
}
const deleteUser = async (userId) => {
  if (!isAdmin.value) return
  if (!confirm('Diesen Benutzer wirklich entfernen?')) return
  try {
    const res = await fetch(`${API_BASE}?action=delete_user`, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-User-Id': currentUser.value?.id || ''
      },
      body: JSON.stringify({ id: userId })
    })
    if (res.ok) {
      await loadAllData()
    }
  } catch (err) {
    console.error('Error deleting user:', err)
  }
}

// Teams CRUD actions
const startCreateTeam = () => {
  teamForm.value = { id: '', name: '', members: [] }
  showTeamForm.value = true
}
const startEditTeam = (team) => {
  teamForm.value = { ...team }
  showTeamForm.value = true
}
const saveTeam = async () => {
  if (!isAdmin.value) return
  try {
    const res = await fetch(`${API_BASE}?action=save_team`, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-User-Id': currentUser.value?.id || ''
      },
      body: JSON.stringify(teamForm.value)
    })
    if (res.ok) {
      showTeamForm.value = false
      await loadAllData()
    }
  } catch (err) {
    console.error('Error saving team:', err)
  }
}
const deleteTeam = async (teamId) => {
  if (!isAdmin.value) return
  if (!confirm('Dieses Team wirklich entfernen?')) return
  try {
    const res = await fetch(`${API_BASE}?action=delete_team`, {
      method: 'POST',
      headers: { 
        'Content-Type': 'application/json',
        'X-User-Id': currentUser.value?.id || ''
      },
      body: JSON.stringify({ id: teamId })
    })
    if (res.ok) {
      await loadAllData()
    }
  } catch (err) {
    console.error('Error deleting team:', err)
  }
}

const downloadBackup = async () => {
  try {
    const res = await fetch(`${API_BASE}?action=download_backup`, {
      method: 'GET',
      headers: {
        'X-User-Id': currentUser.value?.id || ''
      }
    })
    if (res.ok) {
      const blob = await res.blob()
      const url = window.URL.createObjectURL(blob)
      const a = document.createElement('a')
      a.href = url
      a.download = `backup_${new Date().toISOString().slice(0, 19).replace(/T|:/g, '_')}.zip`
      document.body.appendChild(a)
      a.click()
      a.remove()
      window.URL.revokeObjectURL(url)
    } else {
      const err = await res.json()
      alert('Fehler beim Herunterladen des Backups: ' + err.error)
    }
  } catch (err) {
    console.error('Backup download failed:', err)
  }
}

const handleLogin = (user) => {
  currentUser.value = user
  localStorage.setItem('currentUser', JSON.stringify(user))
  loadNotifications()
}

const handleLogout = () => {
  currentUser.value = null
  localStorage.removeItem('currentUser')
}

// Change Password States & Form
const showChangePasswordModal = ref(false)
const changePasswordForm = ref({
  old_password: '',
  new_password: '',
  confirm_password: ''
})

const startChangePassword = () => {
  changePasswordForm.value = { old_password: '', new_password: '', confirm_password: '' }
  showChangePasswordModal.value = true
}

const executePasswordChange = async () => {
  if (changePasswordForm.value.new_password !== changePasswordForm.value.confirm_password) {
    alert('Die neuen Passwörter stimmen nicht überein.')
    return
  }
  try {
    const res = await fetch(`${API_BASE}?action=change_password`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-User-Id': currentUser.value?.id || ''
      },
      body: JSON.stringify({
        old_password: changePasswordForm.value.old_password,
        new_password: changePasswordForm.value.new_password
      })
    })
    const data = await res.json()
    if (res.ok) {
      alert('Ihr Passwort wurde erfolgreich geändert.')
      showChangePasswordModal.value = false
    } else {
      alert('Fehler: ' + (data.error || 'Passwortänderung fehlgeschlagen.'))
    }
  } catch (err) {
    console.error('Failed changing password:', err)
  }
}
</script>

<template>
  <Login v-if="!currentUser" :users="users" :apiBase="API_BASE" @login="handleLogin" />
  <div v-else class="min-h-screen flex flex-col font-sans text-gray-900 dark:text-gray-100 bg-gray-50 dark:bg-dark-bg transition-colors duration-200">
    
    <!-- Unified Header Navigation -->
    <Header 
      v-model:currentTab="currentTab"
      :darkMode="darkMode"
      :currentUser="currentUser"
      :users="users"
      :notifications="notifications"
      @toggleDarkMode="toggleDarkMode"
      @selectCurrentUser="selectCurrentUser"
      @clearNotifications="clearNotifications"
      @logout="handleLogout"
      @changePassword="startChangePassword"
      @clickNotificationTask="handleNotificationTask"
    />

    <!-- Main Views switcher container -->
    <div class="flex-grow flex flex-col min-h-0 min-w-0">
      <Dashboard 
        v-if="currentTab === 'dashboard'"
        :tasks="tasks"
        :projects="projects"
        :totalTasksCount="totalTasksCount"
        :inProgressTasksCount="inProgressTasksCount"
        :completedTasksCount="completedTasksCount"
        :completionRate="completionRate"
        :projectBreakdown="projectBreakdown"
        :highPriorityTasks="highPriorityTasks"
        :totalPlannedHours="totalPlannedHours"
        :totalSpentHours="totalSpentHours"
        @openTask="openEditTaskModal"
        @selectProject="selectedProject = $event; currentTab = 'workspace'"
      />

      <TodayView 
        v-if="currentTab === 'today'"
        :todayTasks="todayTasks"
        :users="users"
        :teams="teams"
        :workLog="workLog"
        v-model:todaySortBy="todaySortBy"
        v-model:todayGrouping="todayGrouping"
        v-model:todayHideDone="todayHideDone"
        @openTask="openEditTaskModal"
      />

      <WorkspaceView 
        v-if="currentTab === 'workspace'"
        :projects="projects"
        :selectedProject="selectedProject"
        :tasks="tasks"
        :users="users"
        :teams="teams"
        :workspaceView="workspaceView"
        :filteredWorkspaceTasks="filteredWorkspaceTasks"
        :currentUser="currentUser"
        :isViewer="isViewer"
        :apiBase="API_BASE"
        @selectProject="selectedProject = $event"
        @setWorkspaceView="workspaceView = $event"
        @openNewTaskModal="openNewTaskModal"
        @openEditTaskModal="openEditTaskModal"
        @openNewProjectModal="showNewProjectModal = true"
        @openQuickImportModal="showQuickImportModal = true"
        @moveTaskStatus="moveTaskStatus"
        @deleteTask="deleteTask"
        @bulkActionCompleted="loadAllData"
        @archiveProject="archiveProject"
      />

      <AdminView 
        v-if="currentTab === 'admin'"
        :users="users"
        :teams="teams"
        :isAdmin="isAdmin"
        :apiBase="API_BASE"
        @startCreateUser="startCreateUser"
        @startEditUser="startEditUser"
        @deleteUser="deleteUser"
        @startCreateTeam="startCreateTeam"
        @startEditTeam="startEditTeam"
        @deleteTeam="deleteTeam"
        @downloadBackup="downloadBackup"
        @projectUnarchived="loadAllData"
      />

      <WorklogView
        v-if="currentTab === 'worklog'"
        :currentUser="currentUser"
        :users="users"
        :apiBase="API_BASE"
      />
    </div>

    <!-- Modals -->
    <TaskModal 
      :show="showNewTaskModal"
      :isEditing="isEditing"
      :taskForm="taskForm"
      :projects="projects"
      :users="users"
      :teams="teams"
      :isViewer="isViewer"
      :apiBase="API_BASE"
      :currentUser="currentUser"
      @close="showNewTaskModal = false"
      @save="saveTask"
      @delete="deleteTask"
      @commentAdded="loadAllData"
      @archive="archiveTask"
    />

    <ProjectModal 
      :show="showNewProjectModal"
      :projects="projects"
      v-model:newProjectCustNum="newProjectCustNum"
      v-model:newProjectName="newProjectName"
      v-model:newProjectParent="newProjectParent"
      @close="showNewProjectModal = false"
      @submit="createProject"
    />

    <UserModal 
      :show="showUserForm"
      :userForm="userForm"
      @close="showUserForm = false"
      @submit="saveUser"
    />

    <TeamModal 
      :show="showTeamForm"
      :teamForm="teamForm"
      :users="users"
      @close="showTeamForm = false"
      @submit="saveTeam"
    />

    <QuickImportModal 
      :show="showQuickImportModal"
      :projects="projects"
      :apiBase="API_BASE"
      :currentUser="currentUser"
      :isViewer="isViewer"
      :users="users"
      :teams="teams"
      @close="showQuickImportModal = false"
      @imported="loadAllData"
      @projectCreated="loadAllData"
    />

    <!-- Change Password Modal -->
    <div v-if="showChangePasswordModal" class="fixed inset-0 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4 z-50 animate-in">
      <div class="bg-white dark:bg-dark-surface rounded-xl w-full max-w-sm overflow-hidden flex flex-col shadow-2xl">
        <header class="bg-gray-50 dark:bg-black/55 border-b border-gray-200 dark:border-teal-950 px-5 py-4 flex items-center justify-between">
          <h3 class="text-sm font-bold text-gray-900 dark:text-white">Passwort ändern</h3>
          <button @click="showChangePasswordModal = false" class="text-gray-400 hover:text-gray-600 cursor-pointer">✕</button>
        </header>
        <form @submit.prevent="executePasswordChange" class="p-5 space-y-4">
          <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5 font-bold">Altes Passwort</label>
            <input v-model="changePasswordForm.old_password" type="password" required placeholder="Geben Sie Ihr altes Passwort ein"
                   class="w-full border border-gray-300 dark:border-teal-950 bg-transparent rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden" />
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5 font-bold">Neues Passwort</label>
            <input v-model="changePasswordForm.new_password" type="password" required placeholder="Neues Passwort festlegen"
                   class="w-full border border-gray-300 dark:border-teal-950 bg-transparent rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden" />
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wider mb-1.5 font-bold">Neues Passwort bestätigen</label>
            <input v-model="changePasswordForm.confirm_password" type="password" required placeholder="Neues Passwort wiederholen"
                   class="w-full border border-gray-300 dark:border-teal-955 bg-transparent rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand/20 dark:focus:ring-dark-brand/20 focus:border-brand dark:focus:border-dark-brand focus:outline-hidden" />
          </div>
          <div class="flex justify-end gap-2 pt-2 border-t border-gray-100 dark:border-teal-950/60">
            <button type="button" @click="showChangePasswordModal = false" class="bg-white dark:bg-black text-gray-700 dark:text-gray-300 border border-gray-300 dark:border-teal-950 px-4 py-2 rounded-lg font-semibold text-xs cursor-pointer">Abbrechen</button>
            <button type="submit" class="bg-brand dark:bg-dark-brand hover:bg-brand-hover dark:hover:bg-dark-brand-hover text-white dark:text-black px-4 py-2 rounded-lg font-semibold text-xs cursor-pointer">Speichern</button>
          </div>
        </form>
      </div>
    </div>

  </div>
</template>

<style>
.dark input, .dark select, .dark textarea {
  color: #f3f4f6;
}
.dark option {
  background-color: #08332f;
  color: #f3f4f6;
}
</style>
