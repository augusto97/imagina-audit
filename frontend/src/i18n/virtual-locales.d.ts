declare module 'virtual:locales' {
  type Part = 'core' | 'report' | 'client' | 'app'
  const loaders: Record<string, Record<Part, () => Promise<{ default: Record<string, unknown> }>>>
  export default loaders
}
