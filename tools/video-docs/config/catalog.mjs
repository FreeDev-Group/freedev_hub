export const chapters = {
    introduction: { role: 'mentee', steps: ['workspace', 'progress'] },
    security: { role: 'root', steps: ['login', 'twoFactor'] },
    dashboard: { role: 'admin', steps: ['overview', 'calendar'] },
    users: { role: 'admin', steps: ['directory', 'filter'] },
    mentorship: { role: 'admin', steps: ['cohorts', 'assignments'] },
    oversight: { role: 'admin', steps: ['center', 'preferences'] },
    mentees: { role: 'mentor', steps: ['create', 'status', 'notifications'] },
    followup: { role: 'mentor', steps: ['meetings', 'plans', 'engagement'] },
    messages: { role: 'mentor', steps: ['conversation', 'send'] },
    projects: { role: 'mentor', steps: ['board', 'list', 'milestones'] },
    reviews: { role: 'mentor', steps: ['evidence', 'approve'] },
    learning: { role: 'mentee', steps: ['training', 'competencies'] },
    evaluations: { role: 'mentee', steps: ['evaluation', 'reports'] },
    resources: { role: 'mentee', steps: ['library', 'search'] },
    github: { role: 'mentor', steps: ['activity', 'identity'] },
    ai: { role: 'mentee', steps: ['question', 'answer'] },
    system: { role: 'root', steps: ['overview', 'features', 'audit'] },
}

export const scenarios = {
    overview: { file: 'platform-overview', chapters: Object.keys(chapters) },
    admin: { file: 'administrator-guide', chapters: ['introduction', 'dashboard', 'users', 'mentorship', 'oversight', 'resources'] },
    mentor: { file: 'mentor-guide', chapters: ['introduction', 'mentees', 'followup', 'messages', 'projects', 'reviews', 'github', 'resources'] },
    mentee: { file: 'mentee-guide', chapters: ['introduction', 'learning', 'evaluations', 'resources', 'ai'] },
    ai: { file: 'ai-guide', chapters: ['ai'] },
}

export function selection(language, scenario) {
    if (!['en', 'fr', 'all'].includes(language)) throw new Error('Language must be en, fr or all.')
    if (scenario !== 'all' && !scenarios[scenario]) throw new Error(`Unknown scenario: ${scenario}`)
    // The default batch is the six deliverables requested in VIDEO_DOCUMENTATION.md.
    if (scenario === 'all') return [
        ...Object.keys(scenarios).map((name) => ({ language: language === 'fr' ? 'fr' : 'en', scenario: name })),
        ...(language === 'all' ? [{ language: 'fr', scenario: 'overview' }] : []),
    ]
    return (language === 'all' ? ['en', 'fr'] : [language]).map((lang) => ({ language: lang, scenario }))
}
