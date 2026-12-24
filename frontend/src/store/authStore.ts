import { create } from 'zustand'

interface AuthState {
  isAuthenticated: boolean
  isLoading: boolean
  csrfToken: string | null
  /** Sigue puesta la contraseña que traían las primeras versiones. */
  publishedPassword: boolean
  setAuthenticated: (value: boolean) => void
  setLoading: (value: boolean) => void
  setCsrfToken: (token: string | null) => void
  setPublishedPassword: (value: boolean) => void
}

export const useAuthStore = create<AuthState>((set) => ({
  isAuthenticated: false,
  isLoading: true,
  csrfToken: null,
  publishedPassword: false,
  setAuthenticated: (value) => set({ isAuthenticated: value }),
  setLoading: (value) => set({ isLoading: value }),
  setCsrfToken: (token) => set({ csrfToken: token }),
  setPublishedPassword: (value) => set({ publishedPassword: value }),
}))
