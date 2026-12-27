import { useDark, useToggle } from '@vueuse/core'

// El modo negro es el diseño principal; el claro solo se usa si la persona lo elige.
export function useTheme() {
  const isDark = useDark({ initialValue: 'dark' })
  return { isDark, toggleDark: useToggle(isDark) }
}
