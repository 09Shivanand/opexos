import { create } from 'zustand'

export type ThemePreference = 'light' | 'dark' | 'system'

const THEME_KEY = 'opexos.theme'
const SIDEBAR_KEY = 'opexos.sidebar'

function read(key: string): string | null {
  try {
    return localStorage.getItem(key)
  } catch {
    return null
  }
}
function write(key: string, value: string) {
  try {
    localStorage.setItem(key, value)
  } catch {
    /* storage unavailable (private mode): preference lasts for this page only */
  }
}

export function applyTheme(pref: ThemePreference) {
  const dark = pref === 'dark' || (pref === 'system' && window.matchMedia?.('(prefers-color-scheme: dark)').matches)
  document.documentElement.classList.toggle('dark', !!dark)
}

interface UiState {
  theme: ThemePreference
  sidebarCollapsed: boolean
  mobileNavOpen: boolean
  setTheme: (t: ThemePreference) => void
  toggleSidebar: () => void
  setMobileNav: (open: boolean) => void
}

export const useUiStore = create<UiState>((set) => ({
  theme: (read(THEME_KEY) as ThemePreference) || 'system',
  sidebarCollapsed: read(SIDEBAR_KEY) === 'collapsed',
  mobileNavOpen: false,
  setTheme: (theme) => {
    write(THEME_KEY, theme)
    applyTheme(theme)
    set({ theme })
  },
  toggleSidebar: () =>
    set((s) => {
      write(SIDEBAR_KEY, s.sidebarCollapsed ? 'expanded' : 'collapsed')
      return { sidebarCollapsed: !s.sidebarCollapsed }
    }),
  setMobileNav: (mobileNavOpen) => set({ mobileNavOpen }),
}))
