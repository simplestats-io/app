// Mirrors App\Sentry\BeforeSend: query strings carry emails and signatures, these paths carry tokens.
export function withoutUrlSecrets(url) {
    return url
        .replace(/[?#].*$/s, '')
        .replace(/\/(reset-password|share|email\/verify\/[^/]+)\/[^/]+/, '/$1/[Filtered]');
}

export function withoutPersonalData(event) {
    if (event.request?.url) {
        event.request.url = withoutUrlSecrets(event.request.url);
    }

    if (event.request?.headers?.Referer) {
        event.request.headers.Referer = withoutUrlSecrets(event.request.headers.Referer);
    }

    for (const { data } of event.breadcrumbs ?? []) {
        for (const key of ['url', 'from', 'to']) {
            if (typeof data?.[key] === 'string') {
                data[key] = withoutUrlSecrets(data[key]);
            }
        }
    }

    // Inline and injected scripts have the page URL as their file name.
    for (const { stacktrace } of event.exception?.values ?? []) {
        for (const frame of stacktrace?.frames ?? []) {
            if (typeof frame.filename === 'string') {
                frame.filename = withoutUrlSecrets(frame.filename);
            }
        }
    }

    return event;
}
