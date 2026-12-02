export type VeratagAdminPage = 'general' | 'disclosures' | 'synchronization' | 'settings'

export type VeratagAdminConfig = {
  channelDashboardUrl: string
  currentUserDisplayName: string
  currentPage: VeratagAdminPage
  formIcons: { selectChevron: string; server: string; userRound: string }
  iconsBaseUrl: string
  restApiBaseUrl: string
  adminAuthHeaderName: string
  adminAuthToken: string
  assetBaseUrl: string
  cmsDisplayName: string
  artifactKind: string
  userLanguage: string
  settingsPageUrl: string
  statusIcons: { failure: string; success: string }
  wordmarkUrl: string
}

declare global {
  interface Window {
    veratagAdminConfig?: unknown
  }
}

export class AdminBootstrapError extends Error {
  constructor(message: string) {
    super(message)
    this.name = 'AdminBootstrapError'
  }
}

function record(value: unknown, where: string): Record<string, unknown> {
  if (value === null || typeof value !== 'object' || Array.isArray(value)) {
    throw new AdminBootstrapError(`Invalid vera[tag] admin configuration: ${where}.`)
  }
  return Object.fromEntries(Object.entries(value))
}

function requiredString(value: unknown, key: string): string {
  if (typeof value !== 'string') {
    throw new AdminBootstrapError(`Missing or invalid vera[tag] configuration field: ${key}.`)
  }
  return value
}

function validPage(value: unknown): VeratagAdminPage {
  if (
    value === 'general' ||
    value === 'disclosures' ||
    value === 'synchronization' ||
    value === 'settings'
  ) {
    return value
  }
  throw new AdminBootstrapError('Unsupported vera[tag] Dashboard page.')
}

export function loadVeratagAdminConfig(): VeratagAdminConfig {
  const source = record(window.veratagAdminConfig, 'window.veratagAdminConfig')
  const form = record(source.formIcons, 'formIcons')
  const status = record(source.statusIcons, 'statusIcons')
  const value: VeratagAdminConfig = {
    channelDashboardUrl: requiredString(source.channelDashboardUrl, 'channelDashboardUrl'),
    currentUserDisplayName: requiredString(source.currentUserDisplayName, 'currentUserDisplayName'),
    currentPage: validPage(source.currentPage),
    formIcons: {
      selectChevron: requiredString(form.selectChevron, 'formIcons.selectChevron'),
      server: requiredString(form.server, 'formIcons.server'),
      userRound: requiredString(form.userRound, 'formIcons.userRound'),
    },
    iconsBaseUrl: requiredString(source.iconsBaseUrl, 'iconsBaseUrl'),
    restApiBaseUrl: requiredString(source.restApiBaseUrl, 'restApiBaseUrl'),
    adminAuthHeaderName: requiredString(source.adminAuthHeaderName, 'adminAuthHeaderName'),
    adminAuthToken: requiredString(source.adminAuthToken, 'adminAuthToken'),
    assetBaseUrl: requiredString(source.assetBaseUrl, 'assetBaseUrl'),
    cmsDisplayName: requiredString(source.cmsDisplayName, 'cmsDisplayName'),
    artifactKind: requiredString(source.artifactKind, 'artifactKind'),
    userLanguage: requiredString(source.userLanguage, 'userLanguage'),
    settingsPageUrl: requiredString(source.settingsPageUrl, 'settingsPageUrl'),
    statusIcons: {
      failure: requiredString(status.failure, 'statusIcons.failure'),
      success: requiredString(status.success, 'statusIcons.success'),
    },
    wordmarkUrl: requiredString(source.wordmarkUrl, 'wordmarkUrl'),
  }
  if (!/^X-[A-Za-z0-9-]+$/.test(value.adminAuthHeaderName) || !value.restApiBaseUrl.endsWith('/')) {
    throw new AdminBootstrapError('Invalid admin API transport configuration.')
  }
  document.title = `vera[tag] ${value.cmsDisplayName} | Kladero`
  return value
}
