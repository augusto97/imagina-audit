import ModuleCard, { isHealthy } from './ModuleCard'
import type { ModuleResult } from '@/types/audit'

/** Primero las áreas que más nota quitan; las no medidas, al final. */
export function sortModules(modules: ModuleResult[]): ModuleResult[] {
  const lost = (m: ModuleResult) => (m.score === null ? -1 : (100 - m.score) * m.weight)
  return [...modules].sort((a, b) => lost(b) - lost(a))
}

/** Áreas con algo que corregir a lo ancho; las que están bien, de dos en dos. */
export default function ModuleList({ modules }: { modules: ModuleResult[] }) {
  const healthy = modules.filter(isHealthy)
  return (
    <>
      {modules.filter((m) => !isHealthy(m)).map((m) => <ModuleCard key={m.id} module={m} />)}
      {healthy.length > 0 && (
        <div className={healthy.length > 1 ? 'grid items-start gap-6 md:grid-cols-2 md:[&>:last-child:nth-child(odd)]:col-span-2' : undefined}>
          {healthy.map((m) => <ModuleCard key={m.id} module={m} />)}
        </div>
      )}
    </>
  )
}
