declare module 'virtual:locales' {
  type Part = 'core' | 'report' | 'app'
  const loaders: Record<string, Record<Part, () => Promise<{ default: Record<string, unknown> }>>>
  export default loaders
}
