import type { SemaphoreLevel } from '@/types/audit'

export interface SitePage {
  url: string
  finalUrl: string
  status: number
  title: string
  description: string
  words: number
  images: number
  imagesNoAlt: number
  ttfb: number
  kb: number
  inSitemap: boolean
  level: SemaphoreLevel
  issues: Record<string, unknown>
}

export interface SiteSummary {
  pages: number
  found: number
  clean: number
  critical: number
  warning: number
  unverified: number
  brokenLinks: number
  linksChecked: number
  medianTtfb: number | null
  hasSitemap: boolean
  soft404: boolean
}

export interface SiteResult {
  summary: SiteSummary
  issues: { code: string; level: SemaphoreLevel; pages: number[] }[]
  pages: SitePage[]
  broken: { url: string; status: number; pages: number[] }[]
}

export interface SiteScan {
  id: number
  url: string
  domain: string
  status: 'pending' | 'running' | 'completed' | 'failed'
  maxPages: number
  pagesDone: number
  pagesTotal: number
  shareToken: string | null
  error: string | null
  createdAt: string
  summary: SiteSummary | null
  result?: SiteResult | null
}
