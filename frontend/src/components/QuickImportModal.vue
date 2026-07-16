<script setup>
import { ref, onMounted, watch, computed } from 'vue'
import { 
  X, 
  FileText, 
  Mail, 
  Code, 
  Upload, 
  CheckCircle2, 
  AlertCircle,
  ArrowRight,
  Loader,
  Inbox
} from 'lucide-vue-next'

const props = defineProps({
  show: Boolean,
  projects: Array,
  apiBase: String,
  currentUser: Object,
  isViewer: Boolean,
  users: Array,
  teams: Array
})

const emit = defineEmits(['close', 'imported', 'projectCreated'])

const activeTab = ref('txt') // txt, email, api
const selectedProject = ref('')
const bulkText = ref('')
const isImporting = ref(false)
const importSuccess = ref(false)
const importMessage = ref('')
const errorMessage = ref('')

// Optional Task Field states
const showAdvanced = ref(false)
const assigneeType = ref('none') // none, user, team
const assigneeUser = ref('')
const assigneeTeam = ref('')
const bulkStatus = ref('todo')
const bulkPriority = ref('medium')
const bulkDueDate = ref('')

// Inline Project Creation states
const showCreateProjectForm = ref(false)
const inlineProjName = ref('')
const inlineProjCustNum = ref('')
const inlineProjParent = ref('')
const isCreatingProject = ref(false)
const pendingSelection = ref('')

// Email integration states
const emails = ref([])
const isLoadingEmails = ref(false)

// Watch projects to select default or handle inline created project selection
watch(() => props.projects, (list) => {
  if (pendingSelection.value && list.includes(pendingSelection.value)) {
    selectedProject.value = pendingSelection.value
    pendingSelection.value = ''
  } else if (list && list.length > 0 && !selectedProject.value) {
    selectedProject.value = list[0]
  }
}, { immediate: true })

const loadMockEmails = async () => {
  if (!props.show) return
  isLoadingEmails.value = true
  try {
    const res = await fetch(`${props.apiBase}?action=list_emails`)
    if (res.ok) {
      emails.value = await res.json()
    }
  } catch (err) {
    console.error('Failed to load mock emails:', err)
  } finally {
    isLoadingEmails.value = false
  }
}

const createProjectInline = async () => {
  const name = inlineProjName.value.trim()
  const parent = inlineProjParent.value
  
  if (!name) {
    alert('Bitte Projektname eingeben.')
    return
  }
  
  let formattedName = ''
  if (parent) {
    formattedName = `${parent}/${name}`
  } else {
    const custNum = inlineProjCustNum.value.trim()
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
  
  isCreatingProject.value = true
  try {
    const res = await fetch(`${props.apiBase}?action=create_project`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-User-Id': props.currentUser?.id || ''
      },
      body: JSON.stringify({ name: formattedName })
    })
    
    if (res.ok) {
      inlineProjName.value = ''
      inlineProjCustNum.value = ''
      inlineProjParent.value = ''
      showCreateProjectForm.value = false
      
      pendingSelection.value = formattedName
      emit('projectCreated', formattedName)
    } else {
      const err = await res.json()
      alert('Fehler beim Erstellen des Projekts: ' + err.error)
    }
  } catch (err) {
    console.error('Failed to create project inline:', err)
  } finally {
    isCreatingProject.value = false
  }
}

watch(() => props.show, (newShow) => {
  if (newShow) {
    importSuccess.value = false
    importMessage.value = ''
    errorMessage.value = ''
    
    // Reset optional task fields
    showAdvanced.value = false
    assigneeType.value = 'none'
    assigneeUser.value = props.users && props.users.length > 0 ? props.users[0].id : ''
    assigneeTeam.value = props.teams && props.teams.length > 0 ? props.teams[0].id : ''
    bulkStatus.value = 'todo'
    bulkPriority.value = 'medium'
    bulkDueDate.value = ''
    
    if (activeTab.value === 'email') {
      loadMockEmails()
    }
  }
})

watch(() => props.users, (list) => {
  if (list && list.length > 0 && !assigneeUser.value) {
    assigneeUser.value = list[0].id
  }
}, { immediate: true })

watch(() => props.teams, (list) => {
  if (list && list.length > 0 && !assigneeTeam.value) {
    assigneeTeam.value = list[0].id
  }
}, { immediate: true })

watch(activeTab, (newTab) => {
  if (newTab === 'email') {
    loadMockEmails()
  }
})

const handleFileUpload = (event) => {
  const file = event.target.files[0]
  if (!file) return
  const reader = new FileReader()
  reader.onload = (e) => {
    bulkText.value = e.target.result
  }
  reader.readAsText(file)
}

const importBulkTasks = async () => {
  if (props.isViewer) return
  if (!selectedProject.value) {
    errorMessage.value = 'Bitte ein Projekt auswählen.'
    return
  }
  if (!bulkText.value.trim()) {
    errorMessage.value = 'Bitte mindestens einen Aufgabentitel eingeben.'
    return
  }
  
  isImporting.value = true
  errorMessage.value = ''
  importSuccess.value = false
  
  const payload = {
    project: selectedProject.value,
    tasks: bulkText.value
  }
  
  if (showAdvanced.value) {
    payload.status = bulkStatus.value
    payload.priority = bulkPriority.value
    payload.due_date = bulkDueDate.value
    
    if (assigneeType.value === 'user' && assigneeUser.value) {
      payload.assignee_user = assigneeUser.value
    } else if (assigneeType.value === 'team' && assigneeTeam.value) {
      payload.assignee_team = assigneeTeam.value
    }
  }
  
  try {
    const res = await fetch(`${props.apiBase}?action=bulk_create_tasks`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-User-Id': props.currentUser?.id || ''
      },
      body: JSON.stringify(payload)
    })
    
    const data = await res.json()
    if (res.ok && data.success) {
      importSuccess.value = true
      importMessage.value = `${data.count} Aufgaben erfolgreich in "${selectedProject.value}" importiert.`
      bulkText.value = ''
      emit('imported')
    } else {
      errorMessage.value = data.error || 'Fehler beim Bulk-Import.'
    }
  } catch (err) {
    errorMessage.value = 'Netzwerkfehler beim Importieren.'
    console.error(err)
  } finally {
    isImporting.value = false
  }
}

const importEmailAsTask = async (email) => {
  if (props.isViewer) return
  if (!selectedProject.value) {
    errorMessage.value = 'Bitte ein Projekt auswählen.'
    return
  }
  
  isLoadingEmails.value = true
  errorMessage.value = ''
  
  try {
    const payload = {
      project: selectedProject.value,
      title: email.subject,
      body: `Absender: ${email.from}\nDatum: ${email.date}\n\n${email.body}`,
      priority: email.subject.toLowerCase().includes('fehler') || email.subject.toLowerCase().includes('dringend') ? 'high' : 'medium'
    }

    if (showAdvanced.value) {
      payload.status = bulkStatus.value
      payload.priority = bulkPriority.value
      payload.due_date = bulkDueDate.value

      if (assigneeType.value === 'user' && assigneeUser.value) {
        payload.assignee_user = assigneeUser.value
      } else if (assigneeType.value === 'team' && assigneeTeam.value) {
        payload.assignee_team = assigneeTeam.value
      }
    }

    const resTask = await fetch(`${props.apiBase}?action=quick_create_task`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-User-Id': props.currentUser?.id || ''
      },
      body: JSON.stringify(payload)
    })
    
    if (resTask.ok) {
      await fetch(`${props.apiBase}?action=archive_email`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-User-Id': props.currentUser?.id || ''
        },
        body: JSON.stringify({ id: email.id })
      })
      
      await loadMockEmails()
      importSuccess.value = true
      importMessage.value = `Aufgabe "${email.subject}" wurde in "${selectedProject.value}" erstellt und E-Mail archiviert.`
      emit('imported')
    } else {
      const err = await resTask.json()
      errorMessage.value = err.error || 'Fehler beim Erstellen der Aufgabe.'
    }
  } catch (err) {
    errorMessage.value = 'Fehler beim E-Mail-Import.'
    console.error(err)
  } finally {
    isLoadingEmails.value = false
  }
}

const absoluteApiBase = computed(() => {
  if (!props.apiBase) return ''
  if (props.apiBase.startsWith('http://') || props.apiBase.startsWith('https://')) {
    return props.apiBase
  }
  if (typeof window !== 'undefined') {
    return window.location.origin + props.apiBase
  }
  return props.apiBase
})

const getCurlSnippet = () => {
  const cleanProj = selectedProject.value || '100001_Posteingang'
  return `curl -X POST "${absoluteApiBase.value}?action=quick_create_task" \\
  -H "Content-Type: application/json" \\
  -H "X-User-Id: ${props.currentUser?.id || 'u_luis'}" \\
  -d '{
    "project": "${cleanProj}",
    "title": "Aufgabe aus Rest API",
    "body": "Beschreibung der Aufgabe",
    "priority": "high",
    "assignee_user": "${props.currentUser?.id || 'u_luis'}"
  }'`
}

const getExportCurlSnippet = () => {
  return `curl -X GET "${absoluteApiBase.value}?action=export_work_logs&format=csv" \\
  -H "X-User-Id: ${props.currentUser?.id || 'u_luis'}" \\
  -o arbeitszeiten_export.csv`
}
</script>

<template>
  <div 
    v-if="show" 
    class="fixed inset-0 bg-black/60 backdrop-blur-xs flex items-center justify-center z-50 p-4 transition-all duration-300"
  >
    <div class="bg-white dark:bg-dark-surface border border-gray-200 dark:border-teal-950 rounded-2xl w-full max-w-3xl flex flex-col shadow-2xl overflow-hidden max-h-[90vh]">
      
      <!-- Modal Header -->
      <header class="p-6 border-b border-gray-150 dark:border-teal-950/60 flex items-center justify-between bg-gray-50 dark:bg-black/50 select-none">
        <div class="flex items-center gap-3">
          <div class="h-10 w-10 bg-brand/10 dark:bg-dark-brand/10 text-brand dark:text-dark-brand rounded-xl flex items-center justify-center">
            <Upload class="h-5 w-5" />
          </div>
          <div>
            <h3 class="font-bold text-gray-900 dark:text-white">Schnell-Import & Schnittstellen</h3>
            <p class="text-[11px] text-gray-500 mt-0.5">Erstellen Sie Aufgaben blitzschnell über verschiedene Kanäle</p>
          </div>
        </div>
        <button 
          @click="emit('close')" 
          class="p-2 text-gray-400 hover:text-gray-700 dark:hover:text-white rounded-lg transition-colors cursor-pointer"
        >
          <X class="h-5 w-5" />
        </button>
      </header>

      <!-- Main Content Tabs -->
      <div class="flex border-b border-gray-150 dark:border-teal-950/60 bg-gray-50/50 dark:bg-black/20 select-none px-6 overflow-x-auto scrollbar-thin whitespace-nowrap">
        <button 
          @click="activeTab = 'txt'"
          :class="[activeTab === 'txt' ? 'border-brand dark:border-dark-brand text-brand dark:text-dark-brand font-bold border-b-2' : 'text-gray-500 hover:text-gray-800 dark:hover:text-gray-300 font-semibold']"
          class="px-4 py-3 text-xs flex items-center gap-1.5 transition-all cursor-pointer shrink-0"
        >
          <FileText class="h-4 w-4" /> TXT / Text Import
        </button>
        <button 
          @click="activeTab = 'email'"
          :class="[activeTab === 'email' ? 'border-brand dark:border-dark-brand text-brand dark:text-dark-brand font-bold border-b-2' : 'text-gray-500 hover:text-gray-800 dark:hover:text-gray-300 font-semibold']"
          class="px-4 py-3 text-xs flex items-center gap-1.5 transition-all cursor-pointer shrink-0"
        >
          <Mail class="h-4 w-4" /> E-Mail Integration
        </button>
        <button 
          @click="activeTab = 'api'"
          :class="[activeTab === 'api' ? 'border-brand dark:border-dark-brand text-brand dark:text-dark-brand font-bold border-b-2' : 'text-gray-500 hover:text-gray-800 dark:hover:text-gray-300 font-semibold']"
          class="px-4 py-3 text-xs flex items-center gap-1.5 transition-all cursor-pointer shrink-0"
        >
          <Code class="h-4 w-4" /> REST API
        </button>
      </div>

      <!-- Modal Body -->
      <div class="p-6 overflow-y-auto flex-grow space-y-6">
        <!-- Target Project Dropdown -->
        <div class="space-y-1.5 select-none">
          <div class="flex items-center justify-between">
            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider">Ziel-Projektordner</label>
            <button 
              v-if="currentUser?.role !== 'viewer'"
              type="button" 
              @click="showCreateProjectForm = !showCreateProjectForm"
              class="text-[10px] text-brand dark:text-dark-brand hover:underline font-bold cursor-pointer"
            >
              {{ showCreateProjectForm ? 'Abbrechen' : '+ Neues Projekt' }}
            </button>
          </div>
          
          <!-- Inline project creation form -->
          <div v-if="showCreateProjectForm" class="p-4 bg-gray-50/50 dark:bg-black/40 border border-gray-200 dark:border-teal-950/60 rounded-xl space-y-3 mt-1.5">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
              <div class="space-y-1">
                <label class="block text-[10px] text-gray-500 font-bold uppercase">Projektname</label>
                <input 
                  type="text" 
                  v-model="inlineProjName" 
                  placeholder="z.B. Web-Redesign"
                  class="w-full bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden"
                >
              </div>
              <div class="space-y-1">
                <label class="block text-[10px] text-gray-500 font-bold uppercase">Übergeordnetes Projekt (Optional)</label>
                <select 
                  v-model="inlineProjParent"
                  class="w-full bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer"
                >
                  <option value="">Keines (Hauptordner)</option>
                  <option v-for="proj in projects.filter(p => !p.includes('/'))" :key="proj" :value="proj">{{ proj }}</option>
                </select>
              </div>
            </div>
            
            <div v-if="!inlineProjParent" class="space-y-1">
              <label class="block text-[10px] text-gray-500 font-bold uppercase">Kundennummer (max. 6 Ziffern)</label>
              <input 
                type="text" 
                v-model="inlineProjCustNum" 
                placeholder="z.B. 100005"
                class="w-full bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden font-mono"
              >
            </div>
            
            <div class="flex justify-end gap-2 pt-1">
              <button 
                type="button" 
                @click="createProjectInline" 
                :disabled="isCreatingProject || !inlineProjName"
                class="bg-brand dark:bg-dark-brand text-white dark:text-black font-bold px-3 py-1.5 rounded-lg text-[10px] transition-all cursor-pointer disabled:opacity-50"
              >
                Projekt erstellen
              </button>
            </div>
          </div>

          <select 
            v-if="!showCreateProjectForm"
            v-model="selectedProject"
            class="w-full bg-gray-100 dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-3 py-2 text-xs font-semibold focus:outline-hidden text-gray-800 dark:text-gray-200 focus:ring-1 focus:ring-brand dark:focus:ring-dark-brand cursor-pointer"
          >
            <option v-for="proj in projects" :key="proj" :value="proj">{{ proj }}</option>
          </select>
        </div>

        <!-- Optional Task Fields (Collapsible to keep UI clean) -->
        <div class="border border-gray-200 dark:border-teal-950/60 rounded-xl p-4 bg-gray-50/30 dark:bg-black/10 select-none">
          <button 
            type="button"
            @click="showAdvanced = !showAdvanced"
            class="w-full flex items-center justify-between text-xs font-bold text-gray-700 dark:text-gray-200 cursor-pointer"
          >
            <span class="flex items-center gap-1.5">⚙️ Standardwerte für alle Aufgaben anpassen (Optional)</span>
            <span class="text-[10px] text-brand dark:text-dark-brand font-bold">{{ showAdvanced ? 'Optionen ausblenden ▲' : 'Optionen anzeigen ▼' }}</span>
          </button>
          
          <div v-if="showAdvanced" class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4 pt-4 border-t border-gray-150 dark:border-teal-950/40 text-left">
            <!-- Assignee -->
            <div class="space-y-1">
              <label class="block text-[10px] font-bold text-gray-450 uppercase tracking-wider">Verantwortlich</label>
              <div class="flex gap-2">
                <select 
                  v-model="assigneeType"
                  class="bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-2 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer w-28"
                >
                  <option value="none">Niemand</option>
                  <option value="user">Mitarbeiter</option>
                  <option value="team">Team</option>
                </select>
                
                <select 
                  v-if="assigneeType === 'user'"
                  v-model="assigneeUser"
                  class="flex-grow bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer"
                >
                  <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
                </select>

                <select 
                  v-if="assigneeType === 'team'"
                  v-model="assigneeTeam"
                  class="flex-grow bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer"
                >
                  <option v-for="t in teams" :key="t.id" :value="t.id">{{ t.name }}</option>
                </select>
              </div>
            </div>

            <!-- Status -->
            <div class="space-y-1">
              <label class="block text-[10px] font-bold text-gray-455 uppercase tracking-wider">Status</label>
              <select 
                v-model="bulkStatus"
                class="w-full bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer"
              >
                <option value="todo">Zu Tun</option>
                <option value="in-progress">In Bearbeitung</option>
                <option value="done">Erledigt</option>
              </select>
            </div>

            <!-- Priority -->
            <div class="space-y-1">
              <label class="block text-[10px] font-bold text-gray-455 uppercase tracking-wider">Priorität</label>
              <select 
                v-model="bulkPriority"
                class="w-full bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer"
              >
                <option value="low">Niedrig</option>
                <option value="medium">Mittel</option>
                <option value="high">Hoch</option>
              </select>
            </div>

            <!-- Due Date -->
            <div class="space-y-1">
              <label class="block text-[10px] font-bold text-gray-455 uppercase tracking-wider">Fälligkeitsdatum</label>
              <input 
                type="date"
                v-model="bulkDueDate"
                class="w-full bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-2.5 py-1 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer"
              >
            </div>
          </div>
        </div>

        <!-- TAB 1: TXT BULK IMPORT -->
        <div v-if="activeTab === 'txt'" class="space-y-4">
          <div class="space-y-1.5">
            <div class="flex items-center justify-between">
              <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider">Aufgaben-Titel (Ein Titel pro Zeile)</label>
              
              <!-- File Upload Trigger -->
              <label class="text-[10px] text-brand dark:text-dark-brand hover:underline font-bold cursor-pointer flex items-center gap-1">
                <Upload class="h-3 w-3" /> .txt Datei laden
                <input 
                  type="file" 
                  accept=".txt" 
                  @change="handleFileUpload" 
                  class="hidden"
                >
              </label>
            </div>
            
            <textarea 
              v-model="bulkText"
              rows="8"
              placeholder="z.B.&#10;Logo für Website entwerfen&#10;Checkout-Fehler beheben&#10;Backups einrichten"
              class="w-full bg-gray-105 dark:bg-black border border-gray-200 dark:border-teal-950 rounded-xl p-3.5 text-xs text-gray-800 dark:text-gray-200 focus:outline-hidden focus:ring-1 focus:ring-brand dark:focus:ring-dark-brand font-mono leading-relaxed"
            ></textarea>
          </div>
          
          <button 
            @click="importBulkTasks"
            :disabled="isImporting || isViewer"
            class="w-full bg-brand dark:bg-dark-brand hover:bg-brand-hover dark:hover:bg-dark-brand-hover disabled:bg-gray-400 dark:disabled:bg-teal-955 text-white font-bold py-2.5 px-4 rounded-xl text-xs flex items-center justify-center gap-2 cursor-pointer transition-all shadow-md"
          >
            <Loader v-if="isImporting" class="h-4 w-4 animate-spin" />
            <span>{{ isImporting ? 'Importiere...' : 'Aufgaben erstellen' }}</span>
          </button>
        </div>

        <!-- TAB 2: EMAIL INTEGRATION -->
        <div v-if="activeTab === 'email'" class="space-y-4">
          <div class="bg-gray-50 dark:bg-black/40 p-4 rounded-xl border border-gray-200 dark:border-teal-950/60 text-xs text-gray-550 space-y-1 select-none">
            <h4 class="font-bold text-gray-800 dark:text-white">Wie funktioniert das?</h4>
            <p>Eingehende E-Mails können automatisch über einen E-Mail-Trigger (MCP-Server) importiert werden. Alternativ können Sie hier unread E-Mails aus der Inbox prüfen und manuell in Ihr ausgewähltes Projekt überführen.</p>
          </div>

          <div v-if="isLoadingEmails" class="py-12 flex flex-col items-center justify-center text-gray-400 gap-2">
            <Loader class="h-8 w-8 animate-spin text-brand dark:text-dark-brand" />
            <span class="text-xs">Lade eingehende E-Mails...</span>
          </div>

          <div v-else-if="emails.length === 0" class="border border-dashed border-gray-250 dark:border-teal-950 p-10 rounded-xl text-center text-gray-400 flex flex-col items-center justify-center gap-2">
            <Inbox class="h-8 w-8 text-gray-300 dark:text-teal-900" />
            <span class="text-xs font-semibold">Der E-Mail-Posteingang ist leer.</span>
            <span class="text-[10px]">Alle eingehenden Nachrichten wurden bereits in Aufgaben konvertiert.</span>
          </div>

          <div v-else class="space-y-3">
            <div 
              v-for="email in emails" 
              :key="email.id"
              class="border border-gray-200 dark:border-teal-950 rounded-xl p-4 bg-gray-50/30 dark:bg-black/20 hover:border-brand dark:hover:border-dark-brand transition-all flex flex-col md:flex-row justify-between items-start md:items-center gap-4"
            >
              <div class="space-y-1 min-w-0 flex-grow text-left">
                <div class="flex items-center gap-2 flex-wrap">
                  <span class="text-[10px] bg-brand/10 text-brand dark:bg-dark-brand/10 dark:text-dark-brand px-2 py-0.5 rounded font-bold uppercase tracking-wider">E-Mail</span>
                  <span class="text-[11px] font-bold text-gray-700 dark:text-gray-200 truncate">{{ email.from }}</span>
                </div>
                <h5 class="text-xs font-bold text-gray-800 dark:text-white truncate">{{ email.subject }}</h5>
                <p class="text-[11px] text-gray-400 truncate">{{ email.body }}</p>
              </div>
              
              <button 
                @click="importEmailAsTask(email)"
                :disabled="isViewer"
                class="bg-brand/10 hover:bg-brand dark:bg-dark-brand/10 dark:hover:bg-dark-brand text-brand hover:text-white dark:text-dark-brand dark:hover:text-black font-bold px-3 py-1.5 rounded-lg text-[10px] shrink-0 transition-all flex items-center gap-1 cursor-pointer border border-brand/20 dark:border-dark-brand/20"
              >
                Konvertieren <ArrowRight class="h-3.5 w-3.5" />
              </button>
            </div>
          </div>
        </div>

        <!-- TAB 3: REST API INFO -->
        <div v-if="activeTab === 'api'" class="space-y-4">
          <div class="bg-gray-50 dark:bg-black/40 p-4 rounded-xl border border-gray-200 dark:border-teal-950/60 text-xs text-gray-550 space-y-2 select-none">
            <h4 class="font-bold text-gray-800 dark:text-white">Direkte Schnittstelle (Rest API)</h4>
            <p>Sie können neue Aufgaben aus Drittsystemen (z. B. Webhooks, CI/CD-Pipelines oder Shell-Scripts) direkt per HTTP POST/GET anlegen.</p>
          </div>

          <div class="space-y-2 select-text">
            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider">Beispiel-Curl Befehl (Aufgabe erstellen)</label>
            <pre class="bg-gray-100 dark:bg-black border border-gray-200 dark:border-teal-955 p-4 rounded-xl text-[10px] text-gray-800 dark:text-gray-300 font-mono leading-relaxed overflow-x-auto select-all whitespace-pre-wrap">{{ getCurlSnippet() }}</pre>
          </div>

          <div class="space-y-2 select-text pt-4 border-t border-gray-150 dark:border-teal-950/40">
            <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider">Beispiel-Curl Befehl (Zeiterfassung exportieren)</label>
            <p class="text-[11px] text-gray-450 dark:text-gray-400">Exportiert die Arbeitszeiten aller Mitarbeiter als Excel-kompatible CSV-Datei (nur für Administratoren, reguläre Mitarbeiter exportieren nur eigene Daten):</p>
            <pre class="bg-gray-100 dark:bg-black border border-gray-200 dark:border-teal-955 p-4 rounded-xl text-[10px] text-gray-800 dark:text-gray-300 font-mono leading-relaxed overflow-x-auto select-all whitespace-pre-wrap">{{ getExportCurlSnippet() }}</pre>
          </div>
        </div>

        <!-- Feedback Messages -->
        <div v-if="importSuccess" class="bg-emerald-55/15 border border-emerald-100 dark:border-emerald-950/40 p-3.5 rounded-xl flex items-center gap-2 text-xs text-emerald-800 dark:text-emerald-400">
          <CheckCircle2 class="h-4.5 w-4.5 shrink-0" />
          <span>{{ importMessage }}</span>
        </div>

        <div v-if="errorMessage" class="bg-red-55/15 border border-red-100 dark:border-red-950/40 p-3.5 rounded-xl flex items-center gap-2 text-xs text-red-800 dark:text-red-400">
          <AlertCircle class="h-4.5 w-4.5 shrink-0" />
          <span>{{ errorMessage }}</span>
        </div>
      </div>
    </div>
  </div>
</template>
