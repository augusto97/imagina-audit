import {
  LayoutDashboard, Users, Settings, MessageSquare,
  CreditCard, SlidersHorizontal, ShieldAlert, ShieldCheck, Server, Archive, Activity, Palette, Home, Package, Languages, UserCog, Gauge, Folder, Globe2, Database, Stethoscope, Code2, FlaskConical, ChartGantt, Download, HardDriveDownload, Eye, Files, Bell, BookOpen,
} from 'lucide-react'

// El menú se agrupa por lo que el admin quiere hacer. El primer grupo es el del
// día a día y siempre está abierto; los demás se pliegan y se abren solos
// cuando la página actual está dentro.
export const NAV_SECTIONS = [
  {
    titleKey: 'nav.sales_section',
    pinned: true,
    items: [
      { to: '/admin/dashboard',   icon: LayoutDashboard, labelKey: 'nav.dashboard' },
      { to: '/admin/leads',       icon: Users,           labelKey: 'nav.leads' },
      { to: '/admin/monitoring',  icon: Eye,             labelKey: 'nav.monitoring' },
      { to: '/admin/site-audit',  icon: Files,           labelKey: 'nav.site_audit' },
      { to: '/admin/performance-lab', icon: FlaskConical,  labelKey: 'nav.perf_lab' },
      { to: '/admin/waterfall',       icon: ChartGantt,    labelKey: 'nav.waterfall' },
    ],
  },
  {
    titleKey: 'nav.report_section',
    items: [
      { to: '/admin/scoring',   icon: SlidersHorizontal,  labelKey: 'nav.scoring' },
      { to: '/admin/plans',     icon: CreditCard,         labelKey: 'nav.plans' },
      { to: '/admin/messages',  icon: MessageSquare,      labelKey: 'nav.messages' },
      { to: '/admin/guides',    icon: BookOpen,           labelKey: 'nav.guides' },
      { to: '/admin/vulnerabilities', icon: ShieldAlert, labelKey: 'nav.vulnerabilities' },
      { to: '/admin/plugin-vault',    icon: Package,     labelKey: 'nav.plugin_vault' },
    ],
  },
  {
    titleKey: 'nav.site_section',
    items: [
      { to: '/admin/home',      icon: Home,               labelKey: 'nav.home_cms' },
      { to: '/admin/branding',  icon: Palette,            labelKey: 'nav.branding' },
      { to: '/admin/embed',     icon: Code2,              labelKey: 'nav.embed' },
      { to: '/admin/languages',    icon: Globe2,             labelKey: 'nav.languages' },
      { to: '/admin/translations', icon: Languages,          labelKey: 'nav.translations' },
    ],
  },
  {
    titleKey: 'nav.accounts_section',
    items: [
      { to: '/admin/users',       icon: UserCog,         labelKey: 'nav.users' },
      { to: '/admin/user-plans',  icon: Gauge,           labelKey: 'nav.user_plans' },
      { to: '/admin/projects',    icon: Folder,          labelKey: 'nav.admin_projects' },
    ],
  },
  {
    titleKey: 'nav.system_section',
    items: [
      { to: '/admin/settings',  icon: Settings,           labelKey: 'nav.general_settings' },
      { to: '/admin/notifications', icon: Bell,           labelKey: 'nav.notices' },
      { to: '/admin/security',  icon: ShieldCheck,        labelKey: 'nav.twofa' },
      { to: '/admin/updates',      icon: Download,           labelKey: 'nav.updates' },
      { to: '/admin/backups',      icon: HardDriveDownload,  labelKey: 'nav.backups' },
      { to: '/admin/database',     icon: Database,           labelKey: 'nav.database' },
      { to: '/admin/retention',    icon: Archive,            labelKey: 'nav.retention' },
      { to: '/admin/queue',     icon: Server,             labelKey: 'nav.queue' },
      { to: '/admin/health',       icon: Activity,           labelKey: 'nav.health' },
      { to: '/admin/diagnostics',  icon: Stethoscope,        labelKey: 'nav.diagnostics' },
    ],
  },
] as const satisfies ReadonlyArray<{
  titleKey: string
  pinned?: boolean
  items: ReadonlyArray<{ to: string; icon: React.ElementType; labelKey: string }>
}>
