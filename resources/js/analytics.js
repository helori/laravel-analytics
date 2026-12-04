// Confirms the current visit once the visitor interacts with the page (moves the mouse,
// touches the screen, scrolls with the wheel or presses a key): the statistics only count
// confirmed visits. Bots, even those running the page's JavaScript in a headless browser,
// load the page and leave without a gesture. Automated browsers (Puppeteer, Selenium…)
// declare navigator.webdriver and are not confirmed either.
//
// The names must match config/analytics.php: call configureAnalytics() first
// when they are not the defaults.

const options = {
    visitCookie: 'analytics_visit',
    optOutCookie: 'analytics_opt_out',
    confirmUrl: '/analytics/confirm',
    // 'interaction': on the visitor's first gesture; 'load': as soon as the script runs
    confirmOn: 'interaction',
};

// Gestures made by a person: the mouse or a pen moving, a touch or a click, the wheel, a key
const GESTURES = ['pointermove', 'pointerdown', 'wheel', 'keydown'];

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
        if(navigator.webdriver || statsRefused() || !currentToken() || alreadyConfirmed()){
            return;
        }
        if(options.confirmOn === 'load'){
            send();
            return;
        }
        const onGesture = event => {
            // Not the events dispatched by a script
            if(!event.isTrusted){
                return;
            }
            GESTURES.forEach(type => window.removeEventListener(type, onGesture, true));
            send();
        };
        GESTURES.forEach(type => window.addEventListener(type, onGesture, { capture: true, passive: true }));
    }catch(e){
        // Tracking never breaks the page
    }
}

function currentToken()
{
    return document.cookie.match(new RegExp(`(?:^|;\\s*)${options.visitCookie}=([^;]+)`))?.[1];
}

function confirmedKey()
{
    return `${options.visitCookie}_confirmed`;
}

function alreadyConfirmed()
{
    try{
        return sessionStorage.getItem(confirmedKey()) === currentToken();
    }catch(e){
        // No storage: one request per page
        return false;
    }
}

function send()
{
    try{
        // Read again: the visit may have been refused or ended since the page loaded
        const token = currentToken();
        if(!token || statsRefused() || alreadyConfirmed()){
            return;
        }
        // Once per visit
        try{
            sessionStorage.setItem(confirmedKey(), token);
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
