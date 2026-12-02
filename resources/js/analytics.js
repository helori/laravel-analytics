// Confirms the current visit once the page has run its JavaScript: the statistics
// only count confirmed visits, bots seldom run scripts. Automated browsers
// (Puppeteer, Selenium…) declare navigator.webdriver and are not confirmed.
//
// The names must match config/analytics.php: call configureAnalytics() first
// when they are not the defaults.

const options = {
    visitCookie: 'analytics_visit',
    optOutCookie: 'analytics_opt_out',
    confirmUrl: '/analytics/confirm',
};

export function configureAnalytics(custom)
{
    Object.assign(options, custom);
}

/**
 * The visitor refused to be counted
 */
export function statsRefused()
{
    return document.cookie.split(/;\s*/).includes(options.optOutCookie + '=1');
}

/**
 * Refuse or accept to be counted: a refusal cookie valid 13 months, read by the server (Tracker::optedOut)
 */
export function setStatsRefused(refused)
{
    const maxAge = refused ? 60 * 60 * 24 * 395 : 0;
    document.cookie = `${options.optOutCookie}=1; Max-Age=${maxAge}; Path=/; SameSite=Lax` + (location.protocol === 'https:' ? '; Secure' : '');
    if(refused){
        // The current visit stops being extended
        document.cookie = `${options.visitCookie}=; Max-Age=0; Path=/`;
    }
}

export function confirmVisit()
{
    try{
        if(navigator.webdriver || statsRefused()){
            return;
        }
        const token = document.cookie.match(new RegExp(`(?:^|;\\s*)${options.visitCookie}=([^;]+)`))?.[1];
        if(!token){
            return;
        }
        // Once per visit
        const key = `${options.visitCookie}_confirmed`;
        try{
            if(sessionStorage.getItem(key) === token){
                return;
            }
            sessionStorage.setItem(key, token);
        }catch(e){
            // No storage: one request per page
        }
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        fetch(options.confirmUrl, {
            method: 'POST',
            keepalive: true,
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
            },
        }).catch(() => {});
    }catch(e){
        // Tracking never breaks the page
    }
}
