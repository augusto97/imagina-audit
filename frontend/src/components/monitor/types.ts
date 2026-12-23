import type { SemaphoreLevel } from '@/types/audit'

export interface ChangeItem {
  id: string
  module: string
  name: string
  level: SemaphoreLevel
  value: string
  before?: { level: SemaphoreLevel; value: string }
}

export interface Progress {
  first?: boolean
  scoreBefore: number
  scoreAfter: number
  levelBefore: SemaphoreLevel
  levelAfter: SemaphoreLevel
  issuesBefore: { critical: number; warning: number }
  issuesAfter: { critical: number; warning: number }
  resolved: ChangeItem[]
  improved: ChangeItem[]
  appeared: ChangeItem[]
  worsened: ChangeItem[]
  pending: ChangeItem[]
  modules: { id: string; name: string; before: number | null; after: number | null; level: SemaphoreLevel }[]
  sameVersion: boolean
}

export interface MonitorRun {
  id: number
  status: 'queued' | 'done' | 'failed'
  score: number | null
  level: SemaphoreLevel | null
  at: string
  resolved: string[]
  appeared: string[]
  auditId?: string | null
  error?: string | null
}

export interface MonitorRow {
  id: number
  name: string
  url: string
  domain: string
  lang: string
  frequency: 'weekly' | 'monthly'
  emails: string[]
  notify: 'changes' | 'always'
  dropPoints: number
  isActive: boolean
  shareToken: string | null
  nextRunAt: string | null
  lastRun: { id: number; status: MonitorRun['status']; score: number | null; level: SemaphoreLevel | null; error: string | null; at: string } | null
  scores: number[]
}

export interface MonitorDetailData extends MonitorRow {
  runs: MonitorRun[]
  baselineRunId: number | null
  progress: Progress | null
}

export interface SharedProgress {
  lang: string
  name: string
  url: string
  domain: string
  frequency: 'weekly' | 'monthly'
  nextRunAt: string | null
  runs: MonitorRun[]
  progress: Progress | null
}
