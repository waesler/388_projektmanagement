<script setup>
import { ref, computed } from 'vue'
import { 
  Sun, 
  Moon, 
  User as UserIcon, 
  Bell, 
  LayoutDashboard, 
  Clock, 
  ListTodo, 
  Shield,
  Trash2,
  LogOut,
  X,
  BarChart2,
  Key
} from 'lucide-vue-next'

const props = defineProps({
  currentTab: String,
  darkMode: Boolean,
  currentUser: Object,
  users: Array,
  notifications: Array
})

const emit = defineEmits([
  'update:currentTab', 
  'toggleDarkMode', 
  'selectCurrentUser', 
  'clearNotifications',
  'logout',
  'changePassword',
  'clickNotificationTask'
])

const showNotifications = ref(false)

const unreadCount = computed(() => {
  return props.notifications.filter(n => !n.read).length
})

const formatDate = (dateStr) => {
  if (!dateStr) return ''
  const date = new Date(dateStr)
  return date.toLocaleString('de-DE', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit' })
}
</script>

<template>
  <header class="bg-white dark:bg-dark-surface border-b border-gray-200 dark:border-teal-950 px-6 py-4 flex flex-col md:flex-row md:items-center md:justify-between gap-4 sticky top-0 z-30 shadow-xs">
    <!-- Left Logo & Info -->
    <div class="flex items-center gap-3">
      <img 
        :src="darkMode ? '/logo-weiss.png' : '/logo.png'" 
        alt="Antigravity Logo" 
        class="h-9 w-auto select-none"
      />
      <div>
        <h1 class="text-lg font-bold tracking-tight text-gray-900 dark:text-white m-0 leading-none">Projektportal</h1>
        <p class="text-xs text-gray-500 dark:text-dark-brand mt-1 font-medium">Aufgabenverwaltung mit Markdown-Dateistruktur</p>
      </div>
    </div>

    <!-- Center Navigation Tabs -->
    <nav class="flex bg-gray-100 dark:bg-black p-1 rounded-xl self-center">
      <button 
        @click="emit('update:currentTab', 'dashboard')"
        :class="[currentTab === 'dashboard' ? 'bg-white dark:bg-dark-surface text-brand dark:text-dark-brand font-semibold shadow-xs' : 'text-gray-600 dark:text-gray-400 hover:text-gray-955 dark:hover:text-white font-medium']"
        class="px-4 py-2 rounded-lg text-xs flex items-center gap-1.5 transition-all cursor-pointer"
      >
        <LayoutDashboard class="h-3.5 w-3.5" /> Dashboard
      </button>
      <button 
        @click="emit('update:currentTab', 'today')"
        :class="[currentTab === 'today' ? 'bg-white dark:bg-dark-surface text-brand dark:text-dark-brand font-semibold shadow-xs' : 'text-gray-600 dark:text-gray-400 hover:text-gray-955 dark:hover:text-white font-medium']"
        class="px-4 py-2 rounded-lg text-xs flex items-center gap-1.5 transition-all cursor-pointer"
      >
        <Clock class="h-3.5 w-3.5" /> Heute
      </button>
      <button 
        @click="emit('update:currentTab', 'worklog')"
        :class="[currentTab === 'worklog' ? 'bg-white dark:bg-dark-surface text-brand dark:text-dark-brand font-semibold shadow-xs' : 'text-gray-600 dark:text-gray-400 hover:text-gray-955 dark:hover:text-white font-medium']"
        class="px-4 py-2 rounded-lg text-xs flex items-center gap-1.5 transition-all cursor-pointer"
      >
        <BarChart2 class="h-3.5 w-3.5" /> Zeiten
      </button>
      <button 
        @click="emit('update:currentTab', 'workspace')"
        :class="[currentTab === 'workspace' ? 'bg-white dark:bg-dark-surface text-brand dark:text-dark-brand font-semibold shadow-xs' : 'text-gray-600 dark:text-gray-400 hover:text-gray-955 dark:hover:text-white font-medium']"
        class="px-4 py-2 rounded-lg text-xs flex items-center gap-1.5 transition-all cursor-pointer"
      >
        <ListTodo class="h-3.5 w-3.5" /> Arbeitsbereich
      </button>
      <button 
        v-if="currentUser?.role === 'admin'"
        @click="emit('update:currentTab', 'admin')"
        :class="[currentTab === 'admin' ? 'bg-white dark:bg-dark-surface text-brand dark:text-dark-brand font-semibold shadow-xs' : 'text-gray-600 dark:text-gray-400 hover:text-gray-955 dark:hover:text-white font-medium']"
        class="px-4 py-2 rounded-lg text-xs flex items-center gap-1.5 transition-all cursor-pointer"
      >
        <Shield class="h-3.5 w-3.5" /> Administration
      </button>
    </nav>

    <!-- Right Controls -->
    <div class="flex items-center justify-end gap-3 relative">
      
      <!-- Notifications Center Bell -->
      <div class="relative">
        <button 
          @click="showNotifications = !showNotifications"
          class="p-2 bg-gray-100 dark:bg-black text-gray-600 dark:text-gray-400 rounded-lg hover:text-brand dark:hover:text-dark-brand transition-colors cursor-pointer relative"
        >
          <Bell class="h-4.5 w-4.5" />
          <span 
            v-if="unreadCount > 0" 
            class="absolute top-1 right-1 h-2 w-2 rounded-full bg-brand dark:bg-dark-brand animate-ping"
          ></span>
          <span 
            v-if="unreadCount > 0" 
            class="absolute top-1 right-1 h-2 w-2 rounded-full bg-brand dark:bg-dark-brand"
          ></span>
        </button>

        <!-- Notifications Dropdown Dialog -->
        <div 
          v-if="showNotifications" 
          class="fixed inset-x-4 top-[72px] md:absolute md:left-auto md:right-0 md:top-auto mt-2.5 w-auto md:w-80 bg-white dark:bg-dark-surface border border-gray-200 dark:border-teal-950 rounded-xl shadow-xl z-50 overflow-hidden flex flex-col max-h-[400px]"
        >
          <header class="bg-gray-50 dark:bg-black px-4 py-3 flex items-center justify-between border-b border-gray-200 dark:border-teal-950/60 select-none">
            <div class="flex items-center gap-2">
              <span class="text-xs font-bold text-gray-700 dark:text-gray-200">Benachrichtigungen</span>
              <button 
                v-if="notifications.length > 0" 
                @click="emit('clearNotifications')"
                class="text-[10px] text-brand dark:text-dark-brand hover:underline font-bold cursor-pointer"
              >
                (Alle lesen)
              </button>
            </div>
            <button 
              @click="showNotifications = false"
              class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-250 p-1 rounded-md hover:bg-gray-200 dark:hover:bg-teal-955 transition-colors cursor-pointer"
              title="Schließen"
            >
              <X class="h-4 w-4" />
            </button>
          </header>
          
          <div class="overflow-y-auto divide-y divide-gray-100 dark:divide-teal-950/40 flex-grow">
            <div v-if="notifications.length === 0" class="p-6 text-center text-xs text-gray-400 dark:text-gray-500">
              Keine neuen Benachrichtigungen vorhanden.
            </div>
            <div 
              v-else
              v-for="notif in notifications" 
              :key="notif.id"
              :class="[notif.read ? 'opacity-60 bg-transparent' : 'bg-brand/5 dark:bg-dark-brand/5 font-semibold']"
              class="p-3.5 text-xs transition-colors flex flex-col gap-1"
            >
              <div class="text-gray-800 dark:text-gray-200 leading-relaxed">{{ notif.text }}</div>
              <div class="flex items-center justify-between mt-1 select-none">
                <button 
                  v-if="notif.project && notif.task_id"
                  @click="emit('clickNotificationTask', notif.project, notif.task_id)"
                  class="text-[10px] text-brand dark:text-dark-brand hover:underline font-bold flex items-center gap-0.5 cursor-pointer"
                >
                  👉 Zur Aufgabe wechseln
                </button>
                <div class="text-[9px] text-gray-400 ml-auto">{{ formatDate(notif.created_at) }}</div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Dark Mode Toggle -->
      <button 
        @click="emit('toggleDarkMode')"
        class="p-2 bg-gray-100 dark:bg-black text-gray-600 dark:text-gray-400 rounded-lg hover:text-brand dark:hover:text-dark-brand transition-colors cursor-pointer"
      >
        <Sun v-if="darkMode" class="h-4.5 w-4.5" />
        <Moon v-else class="h-4.5 w-4.5" />
      </button>

      <!-- User Profile & Logout -->
      <div class="flex items-center gap-3">
        <div class="flex items-center gap-2 bg-gray-55 dark:bg-black border border-gray-200 dark:border-teal-950 px-3 py-1.5 rounded-lg text-xs select-none">
          <UserIcon class="h-3.5 w-3.5 text-brand dark:text-dark-brand" />
          <span class="font-bold text-gray-800 dark:text-gray-200">{{ currentUser?.name }}</span>
          <span class="text-[10px] text-gray-400 font-medium">({{ currentUser?.role === 'admin' ? 'Admin' : currentUser?.role === 'user' ? 'Benutzer' : 'Betrachter' }})</span>
        </div>
        <button 
          @click="emit('changePassword')"
          class="p-2 bg-gray-100 hover:bg-brand/10 dark:bg-black dark:hover:bg-dark-brand/10 text-gray-600 hover:text-brand dark:text-gray-400 dark:hover:text-dark-brand border border-gray-200 dark:border-teal-950 rounded-lg transition-all cursor-pointer font-bold text-xs flex items-center gap-1.5"
          title="Passwort ändern"
        >
          <Key class="h-4 w-4" />
          <span class="hidden sm:inline">Passwort ändern</span>
        </button>
        <button 
          @click="emit('logout')"
          class="p-2 bg-gray-100 hover:bg-red-50 dark:bg-black dark:hover:bg-red-955/20 text-gray-600 hover:text-red-650 dark:text-gray-400 dark:hover:text-red-400 border border-gray-200 dark:border-teal-950 rounded-lg transition-all cursor-pointer font-bold text-xs flex items-center gap-1.5"
          title="Abmelden"
        >
          <LogOut class="h-4 w-4" />
          <span class="hidden sm:inline">Abmelden</span>
        </button>
      </div>
      
    </div>
  </header>
</template>
