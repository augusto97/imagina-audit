import type { SolutionItem } from '@/types/audit'

/** Descripción del problema sin repetir el nombre ("SPF: SPF no…" → "SPF no…"). */
export function solutionText(item: SolutionItem): string {
  if (!item.name) return item.problem
  let text = item.problem.trim()
  // Algunas descripciones ya empiezan por el nombre: puede aparecer dos veces.
  while (text.toLowerCase().startsWith(`${item.name.toLowerCase()}:`)) text = text.slice(item.name.length + 1).trim()
  return text
}
