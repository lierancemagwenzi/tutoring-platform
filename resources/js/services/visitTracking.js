// Records one row per full page load for the admin Analytics page. Ad links
// carry ?source=<platform> (e.g. tutoring.itslearnable.co.za/?source=tiktok);
// loads without one count as "direct". ?utm_source= (added by many ad tools)
// and the older ?ref= are read too. Uniques come from a random ID kept in
// localStorage.
//
// Must run before the router mounts: routes like "/" redirect to /login and
// drop the query string, so the ref has to be read from the original URL.

const VISITOR_KEY = 'visitor_id'

function uuid() {
    if (window.crypto?.randomUUID) {
        return window.crypto.randomUUID()
    }

    // crypto.randomUUID needs a secure context; fall back for plain-http dev.
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0
        return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16)
    })
}

function visitorId() {
    try {
        let id = localStorage.getItem(VISITOR_KEY)
        if (!id) {
            id = uuid()
            localStorage.setItem(VISITOR_KEY, id)
        }
        return id
    } catch {
        // Storage blocked (private mode etc.) — still count the load.
        return uuid()
    }
}

function isAdmin() {
    try {
        return JSON.parse(localStorage.getItem('auth_user') ?? 'null')?.role === 'admin'
    } catch {
        return false
    }
}

function storedToken() {
    try {
        return localStorage.getItem('auth_token')
    } catch {
        return null
    }
}

function send(url, payload, token) {
    const headers = { 'Content-Type': 'application/json', Accept: 'application/json' }
    if (token) {
        headers.Authorization = `Bearer ${token}`
    }

    fetch(url, { method: 'POST', headers, body: JSON.stringify(payload), keepalive: true }).catch(() => {})
}

function adSource() {
    const params = new URLSearchParams(window.location.search)
    return params.get('source') || params.get('utm_source') || params.get('ref')
}

// One call per full page load. Sends the session token if there is one, so
// a load by an already-signed-in user counts as logged in.
export function recordVisit() {
    // Staff checking the dashboard shouldn't inflate the numbers.
    if (isAdmin()) {
        return
    }

    send(
        '/api/visits',
        {
            visitor_id: visitorId(),
            ref: adSource(),
            path: window.location.pathname,
        },
        storedToken(),
    )
}

// Called after a login or registration so this visit counts as logged in.
export function recordLogin(token) {
    send('/api/visits/login', { visitor_id: visitorId() }, token)
}
