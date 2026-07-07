<script setup>
import { ref, computed } from 'vue'
import { 
  CheckCircle,
  Inbox,
  FileText,
  Calendar,
  CheckSquare,
  MessageSquare,
  Clock,
  LayoutGrid,
  Table,
  CalendarRange,
  ChevronDown,
  Search
} from 'lucide-vue-next'

const props = defineProps({
  todayTasks: Array,
  users: Array,
  teams: Array,
  todaySortBy: String,
  todayGrouping: String,
  todayHideDone: Boolean,
  workLog: Array
})

const emit = defineEmits([
  'openTask', 
  'update:todaySortBy', 
  'update:todayGrouping', 
  'update:todayHideDone'
])

// Helpers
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

const hoursWorkedToday = computed(() => {
  if (!props.workLog) return 0.0
  const d = new Date()
  const offset = d.getTimezoneOffset()
  const localToday = new Date(d.getTime() - (offset*60*1000)).toISOString().split('T')[0]
  
  return props.workLog
    .filter(entry => entry.date === localToday)
    .reduce((sum, entry) => sum + Number(entry.hours || 0), 0)
})

const formatHoursWorkedToday = computed(() => {
  const totalMin = Math.round(hoursWorkedToday.value * 60)
  const hrs = Math.floor(totalMin / 60)
  const mins = totalMin % 60
  if (hrs > 0) {
    return `${hrs} Std. ${mins} Min.`
  }
  return `${mins} Min.`
})

const lastSevenDaysChartData = computed(() => {
  const result = []
  const daysOfWeek = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa']
  
  for (let i = 6; i >= 0; i--) {
    const d = new Date()
    d.setDate(d.getDate() - i)
    const offset = d.getTimezoneOffset()
    const dateStr = new Date(d.getTime() - (offset*60*1000)).toISOString().split('T')[0]
    
    const hours = props.workLog
      ? props.workLog
          .filter(entry => entry.date === dateStr)
          .reduce((sum, entry) => sum + Number(entry.hours || 0), 0)
      : 0
      
    result.push({
      label: daysOfWeek[d.getDay()],
      date: dateStr,
      hours: Number(hours.toFixed(2))
    })
  }
  return result
})

const maxChartHours = computed(() => {
  const hoursList = lastSevenDaysChartData.value.map(d => d.hours)
  const max = Math.max(...hoursList)
  return max > 0 ? max : 8.0
})

const getUserName = (id) => {
  const user = props.users.find(u => u.id === id)
  return user ? user.name : id
}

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

// Compute Grouped Tasks
const groupedTodayTasks = computed(() => {
  let list = [...props.todayTasks]
  
  if (props.todayHideDone) {
    list = list.filter(t => t.frontmatter.status !== 'done')
  }

  // Sort
  list.sort((a, b) => {
    if (props.todaySortBy === 'due_date') {
      const d1 = a.frontmatter.due_date || '9999-12-31'
      const d2 = b.frontmatter.due_date || '9999-12-31'
      return d1.localeCompare(d2)
    } else if (props.todaySortBy === 'priority') {
      const w = { high: 3, medium: 2, low: 1 }
      return (w[b.frontmatter.priority] || 0) - (w[a.frontmatter.priority] || 0)
    } else if (props.todaySortBy === 'project') {
      return a.project.localeCompare(b.project)
    }
    return 0
  })

  // Group
  if (props.todayGrouping === 'none') {
    return [{ title: 'Alle heutigen Aufgaben', tasks: list }]
  } else if (props.todayGrouping === 'project') {
    const groups = {}
    list.forEach(t => {
      groups[t.project] = groups[t.project] || []
      groups[t.project].push(t)
    })
    return Object.keys(groups).map(g => ({ title: `Projekt: ${g}`, tasks: groups[g] }))
  } else if (props.todayGrouping === 'status') {
    const groups = { todo: [], 'in-progress': [], done: [] }
    list.forEach(t => {
      if (groups[t.frontmatter.status]) {
        groups[t.frontmatter.status].push(t)
      } else {
        groups['todo'].push(t)
      }
    })
    const map = { todo: 'Zu Tun', 'in-progress': 'In Bearbeitung', done: 'Erledigt' }
    return Object.keys(groups)
      .filter(k => groups[k].length > 0)
      .map(k => ({ title: map[k], tasks: groups[k] }))
  }
  
  return []
})

// View Mode states
const todayViewMode = ref('table') // list, table, gantt
const tableSearch = ref('')
const tableSortField = ref('due_date')
const tableSortAsc = ref(true)
const expandedTableTasks = ref({})
const expandedGanttTasks = ref({})

const toggleTableSubtasks = (taskId) => {
  expandedTableTasks.value[taskId] = !expandedTableTasks.value[taskId]
}
const toggleGanttSubtasks = (taskId) => {
  expandedGanttTasks.value[taskId] = !expandedGanttTasks.value[taskId]
}

const toggleSort = (field) => {
  if (tableSortField.value === field) {
    tableSortAsc.value = !tableSortAsc.value
  } else {
    tableSortField.value = field
    tableSortAsc.value = true
  }
}

const sortedTodayTableTasks = computed(() => {
  let list = [...props.todayTasks]
  
  if (props.todayHideDone) {
    list = list.filter(t => t.frontmatter.status !== 'done')
  }
  
  if (tableSearch.value) {
    const term = tableSearch.value.toLowerCase()
    list = list.filter(t => 
      (t.frontmatter.title || '').toLowerCase().includes(term) ||
      (t.body || '').toLowerCase().includes(term)
    )
  }
  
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
  <div class="p-6 md:p-8 space-y-8 max-w-7xl mx-auto w-full flex-grow flex flex-col">
    <!-- Header Controls -->
    <div class="bg-white dark:bg-dark-surface rounded-2xl border border-gray-200 dark:border-teal-950 p-6 shadow-xs flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
      <div>
        <h2 class="text-xl font-bold tracking-tight text-gray-900 dark:text-white">Persönliche Tagesübersicht</h2>
        <p class="text-xs text-gray-500 mt-0.5">Aufgaben, die Ihnen oder Ihrem Team direkt zugewiesen wurden.</p>
      </div>

      <!-- Filters, Sorting & Layout Switcher -->
      <div class="flex flex-wrap items-center gap-4 text-xs font-semibold text-gray-500 w-full lg:w-auto justify-between lg:justify-end">
        <!-- Layout Switcher -->
        <div class="flex bg-gray-100 dark:bg-black p-1 rounded-xl">
          <button 
            @click="todayViewMode = 'list'"
            :class="[todayViewMode === 'list' ? 'bg-white dark:bg-dark-surface text-brand dark:text-dark-brand font-bold shadow-xs' : 'text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200']"
            class="px-3 py-1.5 rounded-lg text-xs transition-all cursor-pointer flex items-center gap-1.5"
          >
            <LayoutGrid class="h-3.5 w-3.5" /> Liste
          </button>
          <button 
            @click="todayViewMode = 'table'"
            :class="[todayViewMode === 'table' ? 'bg-white dark:bg-dark-surface text-brand dark:text-dark-brand font-bold shadow-xs' : 'text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200']"
            class="px-3 py-1.5 rounded-lg text-xs transition-all cursor-pointer flex items-center gap-1.5"
          >
            <Table class="h-3.5 w-3.5" /> Tabelle
          </button>
          <button 
            @click="todayViewMode = 'gantt'"
            :class="[todayViewMode === 'gantt' ? 'bg-white dark:bg-dark-surface text-brand dark:text-dark-brand font-bold shadow-xs' : 'text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200']"
            class="px-3 py-1.5 rounded-lg text-xs transition-all cursor-pointer flex items-center gap-1.5"
          >
            <CalendarRange class="h-3.5 w-3.5" /> Gantt
          </button>
        </div>


        <!-- Hide Done Toggle -->
        <label class="flex items-center gap-2 text-gray-650 dark:text-gray-400 font-medium cursor-pointer">
          <input 
            type="checkbox" 
            :checked="todayHideDone"
            @change="emit('update:todayHideDone', $event.target.checked)"
            class="rounded text-brand dark:text-dark-brand focus:ring-brand"
          >
          Erledigte ausblenden
        </label>
      </div>
    </div>

    <!-- Zeiterfassung Panel -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-2">
      <!-- Worked Today Card -->
      <div class="bg-white dark:bg-dark-surface p-6 rounded-2xl border border-gray-200 dark:border-teal-950 shadow-xs flex items-center justify-between col-span-1">
        <div class="space-y-1">
          <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">Deine Arbeitszeit heute</p>
          <h3 class="text-2xl font-black text-brand dark:text-dark-brand pt-1">{{ formatHoursWorkedToday }}</h3>
          <p class="text-[10px] text-gray-400 font-medium">Basiert auf gestoppten und manuellen Zeiteinträgen</p>
        </div>
        <div class="h-12 w-12 bg-brand/10 dark:bg-dark-brand/10 text-brand dark:text-dark-brand rounded-xl flex items-center justify-center">
          <Clock class="h-6 w-6" />
        </div>
      </div>

      <!-- Chart Card (7 Days) -->
      <div class="bg-white dark:bg-dark-surface p-5 rounded-2xl border border-gray-200 dark:border-teal-950 shadow-xs col-span-1 md:col-span-2 flex flex-col justify-between min-h-[140px]">
        <div class="flex items-center justify-between mb-2">
          <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">Letzte 7 Tage (Stunden)</p>
          <span class="text-[10px] text-gray-450 font-semibold select-none">Ø {{ (lastSevenDaysChartData.reduce((sum, d) => sum + d.hours, 0) / 7).toFixed(1) }} Std./Tag</span>
        </div>
        
        <!-- SVG bar chart -->
        <div class="flex items-end justify-between h-20 w-full pt-2 pr-2">
          <div 
            v-for="day in lastSevenDaysChartData" 
            :key="day.date"
            class="flex flex-col items-center flex-1 group"
          >
            <!-- Bar tooltip showing hours -->
            <div class="relative w-full flex justify-center">
              <span class="absolute -top-6 bg-black text-white dark:bg-teal-955/90 text-[9px] font-bold px-1.5 py-0.5 rounded opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none whitespace-nowrap shadow-md z-10 border border-teal-900/50">
                {{ day.hours.toFixed(1) }} Std.
              </span>
            </div>
            
            <!-- Bar -->
            <div class="w-7 bg-gray-150 dark:bg-black rounded-t-md h-12 overflow-hidden border border-gray-200/50 dark:border-teal-950/30 flex items-end">
              <div 
                :style="{ height: `${(day.hours / maxChartHours) * 100}%` }"
                :class="[day.hours > 0 ? 'bg-brand dark:bg-dark-brand' : 'bg-transparent']"
                class="w-full rounded-t-sm transition-all duration-500"
              ></div>
            </div>
            
            <!-- Label -->
            <span class="text-[9px] font-bold text-gray-400 mt-1.5 uppercase select-none">{{ day.label }}</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Render List (grouped/grid style) -->
    <div v-if="todayViewMode === 'list'" class="space-y-6 flex-grow">
      <!-- Controls moved down near the cards -->
      <div v-if="todayTasks.length > 0" class="flex flex-wrap items-center justify-end gap-4 text-xs font-semibold text-gray-550 dark:text-gray-400 bg-gray-50/50 dark:bg-black/20 p-4 rounded-xl border border-gray-150 dark:border-teal-950/40 select-none">
        <div class="flex items-center gap-2">
          <span>Sortieren nach:</span>
          <select 
            :value="todaySortBy"
            @change="emit('update:todaySortBy', $event.target.value)"
            class="bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer"
          >
            <option value="due_date">Fälligkeit</option>
            <option value="priority">Priorität</option>
            <option value="project">Projekt</option>
          </select>
        </div>

        <div class="flex items-center gap-2">
          <span>Gruppieren nach:</span>
          <select 
            :value="todayGrouping"
            @change="emit('update:todayGrouping', $event.target.value)"
            class="bg-white dark:bg-black border border-gray-200 dark:border-teal-950 rounded-lg px-2.5 py-1.5 text-xs text-gray-700 dark:text-gray-300 font-semibold focus:outline-hidden cursor-pointer"
          >
            <option value="none">Keine</option>
            <option value="project">Projekt</option>
            <option value="status">Status</option>
          </select>
        </div>
      </div>
      <div v-if="todayTasks.length === 0" class="bg-white dark:bg-dark-surface rounded-2xl border border-gray-200 dark:border-teal-950 p-12 text-center text-gray-400">
        <CheckCircle class="h-12 w-12 text-gray-350 dark:text-teal-900/50 mx-auto mb-3" />
        <p class="text-sm font-bold text-gray-800 dark:text-gray-300">Wunderbar!</p>
        <p class="text-xs mt-1">Für Sie liegen heute keine zugewiesenen Aufgaben vor.</p>
      </div>

      <div 
        v-else
        v-for="group in groupedTodayTasks" 
        :key="group.title" 
        class="space-y-3"
      >
        <h3 class="text-xs font-bold uppercase tracking-wider text-gray-450 dark:text-dark-brand border-b border-gray-100 dark:border-teal-950/60 pb-1.5 mb-3">{{ group.title }}</h3>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div 
            v-for="task in group.tasks" 
            :key="task.id"
            @click="emit('openTask', task)"
            class="bg-white dark:bg-dark-surface border border-gray-200 dark:border-teal-950 rounded-xl p-5 shadow-xs hover:shadow-md hover:border-brand dark:hover:border-dark-brand transition-all flex flex-col justify-between cursor-pointer group"
          >
            <div>
              <div class="flex items-center justify-between mb-3">
                <span class="flex items-center gap-1.5 text-[10px] text-gray-500 dark:text-gray-405 font-bold bg-gray-100 dark:bg-black border border-gray-200 dark:border-teal-950 px-2 py-0.5 rounded-full uppercase tracking-wider">
                  <Inbox v-if="task.project === '100001_Posteingang'" class="h-3 w-3" /> <FileText v-else class="h-3 w-3" /> {{ task.project }}
                </span>
                
                <span 
                  :class="[
                    task.frontmatter.priority === 'high' ? 'bg-red-55/10 text-red-700 border-red-100 dark:text-red-400 dark:border-red-900/40' :
                    task.frontmatter.priority === 'medium' ? 'bg-amber-55/10 text-amber-700 border-amber-100 dark:text-amber-400 dark:border-amber-900/40' :
                    'bg-emerald-55/10 text-emerald-700 border-emerald-100 dark:text-emerald-400 dark:border-emerald-900/40'
                  ]"
                  class="px-2 py-0.5 rounded text-[10px] font-bold border capitalize"
                >
                  {{ task.frontmatter.priority === 'high' ? 'Hoch' : task.frontmatter.priority === 'medium' ? 'Mittel' : 'Niedrig' }}
                </span>
              </div>

              <h4 class="font-bold text-gray-800 dark:text-white text-sm mb-2 group-hover:text-brand dark:group-hover:text-dark-brand transition-colors">
                {{ task.frontmatter.title }}
              </h4>

              <!-- Progress & Comments inside card -->
              <div class="flex flex-wrap items-center gap-3 mb-3">
                <div v-if="getSubtaskStats(task).total > 0" class="text-[10px] text-gray-400 flex items-center gap-1">
                  <CheckSquare class="h-3.5 w-3.5 text-brand dark:text-dark-brand" />
                  <span>Unteraufgaben: {{ getSubtaskStats(task).done }}/{{ getSubtaskStats(task).total }}</span>
                </div>
                <div v-if="task.comments_count > 0" class="text-[10px] text-brand dark:text-dark-brand flex items-center gap-1 bg-brand/5 dark:bg-dark-brand/5 px-1.5 py-0.5 rounded-md border border-brand/10 dark:border-dark-brand/10">
                  <MessageSquare class="h-3.5 w-3.5" />
                  <span class="font-bold">{{ task.comments_count }} {{ task.comments_count === 1 ? 'Kommentar' : 'Kommentare' }}</span>
                </div>
                <div v-if="task.frontmatter.planned_hours > 0 || task.frontmatter.spent_hours > 0 || task.frontmatter.timer_start" 
                     :class="[
                       task.frontmatter.timer_start 
                         ? 'bg-red-50 dark:bg-red-955/20 text-red-500 border-red-200 dark:border-red-900/50 animate-pulse font-bold' 
                         : (task.frontmatter.planned_hours > 0 && task.frontmatter.spent_hours > task.frontmatter.planned_hours ? 'bg-red-50 dark:bg-red-955/10 text-red-500 border-red-150 dark:border-red-950/50' : 'text-gray-450')
                     ]"
                     class="text-[10px] flex items-center gap-1 bg-gray-50 dark:bg-black px-1.5 py-0.5 rounded-md border border-gray-150 dark:border-teal-950 select-none">
                  <Clock class="h-3 w-3" />
                  <span>Zeit: {{ formatHoursShort(task.frontmatter.spent_hours) }}{{ task.frontmatter.planned_hours > 0 ? ' / ' + formatHoursShort(task.frontmatter.planned_hours) : '' }}</span>
                  <span v-if="task.frontmatter.timer_start" class="h-1.5 w-1.5 bg-red-500 rounded-full inline-block animate-ping"></span>
                </div>
              </div>
            </div>

            <!-- Task card details footer -->
            <div class="flex items-center justify-between text-[11px] text-gray-400 dark:text-gray-500 pt-3 border-t border-gray-100 dark:border-teal-950/70">
              <span v-if="task.frontmatter.due_date" class="flex items-center gap-1 font-medium text-amber-600 dark:text-amber-405">
                <Calendar class="h-3.5 w-3.5" /> {{ formatDateGerman(task.frontmatter.due_date) }}
              </span>
              <span class="capitalize ml-auto px-2 py-0.5 rounded text-[9px] bg-gray-100 dark:bg-black border border-gray-200 dark:border-teal-950 text-gray-600 dark:text-gray-400">
                {{ task.frontmatter.status === 'todo' ? 'Zu Tun' : task.frontmatter.status === 'in-progress' ? 'In Bearbeitung' : 'Erledigt' }}
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- TABLE / LIST VIEW SUB-VIEW -->
    <div v-if="todayViewMode === 'table'" class="bg-white dark:bg-dark-surface border border-gray-200 dark:border-teal-950 rounded-2xl p-6 shadow-xs flex-grow flex flex-col min-w-0">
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
            <template v-for="task in sortedTodayTableTasks" :key="task.id">
              <tr 
                @click="emit('openTask', task)"
                class="hover:bg-gray-50/50 dark:hover:bg-black/35 cursor-pointer transition-all border-b border-gray-100 dark:border-teal-950/40"
                :class="[expandedTableTasks[task.id] ? 'bg-gray-50/20 dark:bg-black/10' : '']"
              >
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
                      task.frontmatter.priority === 'high' ? 'bg-red-55/10 text-red-700 border-red-100 dark:text-red-400 dark:border-red-900/40' :
                      task.frontmatter.priority === 'medium' ? 'bg-amber-55/10 text-amber-700 border-amber-100 dark:text-amber-400 dark:border-amber-900/40' :
                      'bg-emerald-55/10 text-emerald-700 border-emerald-100 dark:text-emerald-400 dark:border-emerald-900/40'
                    ]"
                    class="px-2 py-0.5 rounded font-bold text-[10px]"
                  >
                    {{ task.frontmatter.priority === 'high' ? 'Hoch' : task.frontmatter.priority === 'medium' ? 'Mittel' : 'Niedrig' }}
                  </span>
                </td>
                <td class="py-4 px-2 text-gray-500 font-medium">{{ formatDateGerman(task.frontmatter.due_date) || 'Kein Datum' }}</td>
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
                  <span class="text-gray-350" v-else>-</span>
                </td>
                <td class="py-4 px-2">
                  <span v-if="task.comments_count > 0" class="flex items-center gap-1 font-bold text-brand dark:text-dark-brand">
                    <MessageSquare class="h-3.5 w-3.5" /> {{ task.comments_count }}
                  </span>
                  <span class="text-gray-350" v-else>-</span>
                </td>
              </tr>
              <!-- Expanded Subtasks for Table -->
              <tr v-if="expandedTableTasks[task.id] && getSubtaskStats(task).total > 0" class="bg-gray-50/20 dark:bg-black/10 select-none">
                <td colspan="9" class="py-3 px-6">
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
    <div v-if="todayViewMode === 'gantt'" class="bg-white dark:bg-dark-surface border border-gray-200 dark:border-teal-950 rounded-2xl p-6 shadow-xs flex-grow flex flex-col min-w-[900px] overflow-x-auto">
      <div class="flex items-center gap-2 text-xs text-gray-500 mb-4 bg-gray-50 dark:bg-black p-3 rounded-xl border border-gray-200 dark:border-teal-950/50">
        <Calendar class="h-4 w-4 text-brand dark:text-dark-brand" /> 
        <span>Darstellung eines 25-tägigen Zeitfensters für Ihre heutigen Aufgaben.</span>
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
          <div v-if="todayTasks.length === 0" class="text-center py-12 text-gray-400 text-xs">Keine Aufgaben für heute vorhanden.</div>
          <template v-else>
            <div 
              v-for="task in (todayHideDone ? todayTasks.filter(t => t.frontmatter.status !== 'done') : todayTasks)" 
              :key="task.id"
              @click="emit('openTask', task)"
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
                
                <!-- Expanded Subtasks in Gantt pane -->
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

              <!-- Bar graph area -->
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

                <!-- Gantt Bar -->
                <div class="w-full relative h-6 self-center">
                  <div 
                    :style="getTaskGanttSpan(task)"
                    :class="[
                      task.frontmatter.status === 'done' ? 'bg-emerald-500/80 border-emerald-600' :
                      task.frontmatter.status === 'in-progress' ? 'bg-brand/85 border-brand dark:bg-dark-brand/85 dark:border-dark-brand' :
                      'bg-amber-500/75 border-amber-600'
                    ]"
                    class="absolute h-full rounded-md border flex items-center px-2 text-white font-black text-[9px] shadow-xs select-none overflow-hidden transition-all truncate"
                  >
                    {{ task.frontmatter.title }}
                  </div>
                </div>
              </div>
            </div>
          </template>
        </div>
      </div>
    </div>
  </div>
</template>
