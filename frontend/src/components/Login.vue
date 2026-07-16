<script setup>
import { ref } from 'vue'
import { ShieldAlert, CheckCircle } from 'lucide-vue-next'

const props = defineProps({
  users: Array,
  apiBase: String
})

const emit = defineEmits(['login'])

const selectedUserId = ref('')
const typedInput = ref('')
const passwordInput = ref('')
const loginError = ref('')

const handleLogin = async () => {
  loginError.value = ''
  
  let userEmailOrId = ''
  if (selectedUserId.value) {
    const user = props.users.find(u => u.id === selectedUserId.value)
    if (user) {
      userEmailOrId = user.email || user.id
    }
  } else {
    userEmailOrId = typedInput.value.trim()
  }

  if (!userEmailOrId) {
    loginError.value = 'Bitte wählen Sie ein Profil aus oder geben Sie Ihren Namen/E-Mail ein.'
    return
  }

  if (!passwordInput.value) {
    loginError.value = 'Bitte geben Sie Ihr Passwort ein.'
    return
  }

  try {
    const res = await fetch(`${props.apiBase}?action=login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        username: userEmailOrId,
        password: passwordInput.value
      })
    })
    
    const data = await res.json()
    if (res.ok && data.success) {
      emit('login', data.user, data.pb_token)
    } else {
      loginError.value = data.error || 'Ungültiges Passwort oder Benutzer nicht gefunden.'
    }
  } catch (err) {
    console.error('Login request failed:', err)
    loginError.value = 'Verbindung zum Authentifizierungsserver fehlgeschlagen.'
  }
}
</script>

<template>
  <div class="min-h-screen flex items-center justify-center bg-radial from-[#041a18] to-black px-4 font-sans text-gray-100 selection:bg-brand selection:text-white">
    <!-- Login Card -->
    <div class="relative w-full max-w-md bg-white/5 dark:bg-black/45 backdrop-blur-md border border-teal-950/60 p-8 rounded-3xl shadow-2xl flex flex-col items-center animate-in">
      
      <!-- Top Glow Decoration -->
      <div class="absolute -top-10 left-1/2 -translate-x-1/2 h-20 w-40 bg-brand/20 dark:bg-dark-brand/20 blur-2xl rounded-full pointer-events-none"></div>

      <!-- App Logo -->
      <img 
        src="/logo-weiss.png" 
        alt="Antigravity Logo" 
        class="h-12 w-auto select-none mb-6"
      />

      <h2 class="text-xl font-bold tracking-tight text-white mb-1">Projektportal</h2>
      <p class="text-xs text-gray-400 font-medium mb-8 text-center">Melden Sie sich an, um auf die inhouse Projektverwaltung zuzugreifen.</p>

      <!-- Form -->
      <form @submit.prevent="handleLogin" class="w-full space-y-5">
        
        <!-- Error message -->
        <div v-if="loginError" class="p-3.5 bg-red-950/20 border border-red-900/50 text-red-400 rounded-xl text-xs flex items-start gap-2.5">
          <ShieldAlert class="h-4.5 w-4.5 shrink-0 mt-0.5" />
          <span>{{ loginError }}</span>
        </div>

        <!-- Dropdown Selector -->
        <div>
          <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-2">Mitarbeiter-Konto auswählen</label>
          <div class="relative">
            <select 
              v-model="selectedUserId"
              @change="typedInput = ''"
              class="w-full border border-teal-950 bg-black/60 rounded-xl px-4 py-3 text-xs focus:ring-2 focus:ring-dark-brand/20 focus:border-dark-brand focus:outline-hidden cursor-pointer text-gray-200"
            >
              <option value="">-- Profil auswählen --</option>
              <option v-for="user in users" :key="user.id" :value="user.id">
                👤 {{ user.name }} ({{ user.role === 'admin' ? 'Admin' : user.role === 'user' ? 'Benutzer' : 'Betrachter' }})
              </option>
            </select>
          </div>
        </div>

        <div class="flex items-center my-2">
          <div class="flex-grow border-t border-teal-950/50"></div>
          <span class="mx-3 text-[10px] font-bold text-gray-500 uppercase">Oder</span>
          <div class="flex-grow border-t border-teal-950/50"></div>
        </div>

        <!-- Manual text input -->
        <div>
          <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-2">E-Mail oder Benutzername</label>
          <div class="relative">
            <input 
              v-model="typedInput"
              type="text"
              @input="selectedUserId = ''"
              placeholder="z.B. luis@smallcompany.com"
              class="w-full border border-teal-950 bg-black/60 rounded-xl px-4 py-3 text-xs focus:ring-2 focus:ring-dark-brand/20 focus:border-dark-brand focus:outline-hidden text-gray-200"
            >
          </div>
        </div>

        <!-- Password input -->
        <div>
          <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-wider mb-2">Passwort</label>
          <div class="relative">
            <input 
              v-model="passwordInput"
              type="password"
              required
              placeholder="Geben Sie Ihr Passwort ein"
              class="w-full border border-teal-950 bg-black/60 rounded-xl px-4 py-3 text-xs focus:ring-2 focus:ring-dark-brand/20 focus:border-dark-brand focus:outline-hidden text-gray-200"
            >
          </div>
        </div>

        <!-- Submit Button -->
        <button 
          type="submit"
          class="w-full bg-brand dark:bg-dark-brand hover:bg-brand-hover dark:hover:bg-dark-brand-hover text-white dark:text-black font-bold py-3.5 px-4 rounded-xl text-xs shadow-md transition-all select-none cursor-pointer flex items-center justify-center gap-2"
        >
          <CheckCircle class="h-4.5 w-4.5" />
          <span>Sicher anmelden</span>
        </button>

      </form>

      <!-- Bottom Info -->
      <p class="text-[10px] text-gray-550 font-medium mt-6 text-center select-none">
        Internes Portal • Gesichert durch PocketBase Authentifizierung
      </p>

    </div>
  </div>
</template>
