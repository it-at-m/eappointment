let trackingInitialized = false;

function consumeSuccessEvent() {
    const currentUrl = new URL(window.location.href);
    const successEvent = currentUrl.searchParams.get('matomoEvent');

    if (successEvent !== null) {
        currentUrl.searchParams.delete('matomoEvent');
        window.history.replaceState(window.history.state, '', currentUrl.href);
    }

    return successEvent;
}

export default function initMatomoTracking() {
    const successEvent = consumeSuccessEvent();
    const config = document.getElementById('matomo-tracking');

    if (!config) {
        return;
    }

    const { url, siteId, page, title } = config.dataset;

    if (!url || !/^[1-9]\d*$/.test(siteId || '') || !page || !title) {
        return;
    }

    let trackerUrl;

    try {
        trackerUrl = new URL(url);

        if (trackerUrl.protocol !== 'https:') {
            return;
        }
    } catch {
        return;
    }

    const baseUrl = trackerUrl.href.replace(/\/+$/, '') + '/';
    const paq = window._paq = window._paq || [];

    paq.push(['setTrackerUrl', baseUrl + 'matomo.php']);
    paq.push(['setSiteId', siteId]);

    paq.push(['disableCookies']);
    paq.push(['setDoNotTrack', true]);
    paq.push(['disableCampaignParameters']);
    paq.push(['disableBrowserFeatureDetection']);
    paq.push(['disablePerformanceTracking']);

    paq.push(['setCustomUrl',
        window.location.origin + '/analytics/admin/' + page
    ]);

    paq.push(['setReferrerUrl',
        window.location.origin + '/analytics/admin/'
    ]);

    paq.push(['setDocumentTitle', title]);
    paq.push(['trackPageView']);

    const script = document.createElement('script');
    script.async = true;
    script.src = baseUrl + 'matomo.js';
    script.referrerPolicy = 'no-referrer';

    document.head.appendChild(script);
    trackingInitialized = true;

    if (successEvent === 'redirect_appointment' &&
        ['workstation', 'counter'].includes(page)) {
        trackEvent('Sachbearbeiterplatz', 'redirect_appointment');
    }
}

export function trackEvent(category, action) {
    if (!trackingInitialized) {
        return;
    }

    try {
        window._paq.push(['trackEvent', category, action]);
    } catch {
        console.warn('Matomo event tracking failed');
    }
}
