// Small fetch helpers for the Laravel endpoints. Errors carry the server's message, ready to show.

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

export class ApiError extends Error {
    constructor(message, status, errors = {}, body = null) {
        super(message);
        this.status = status;
        this.errors = errors;
        this.body = body;
    }
}

async function handle(response) {
    const body = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
    if (!response.ok) {
        throw new ApiError(body?.message ?? `The server answered ${response.status}.`, response.status, body?.errors ?? {}, body);
    }
    return body;
}

export async function getJson(url) {
    return handle(await fetch(url, { headers: { Accept: 'application/json' } }));
}

/** POST a FormData (files) or a plain object (sent as JSON). */
export async function post(url, data) {
    return request('POST', url, data);
}

/** Any method; data is a FormData (files), a plain object (sent as JSON) or nothing. */
export async function request(method, url, data = undefined) {
    const isForm = data instanceof FormData;
    return handle(
        await fetch(url, {
            method,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf(),
                ...(isForm ? {} : { 'Content-Type': 'application/json' }),
            },
            body: data === undefined ? undefined : isForm ? data : JSON.stringify(data),
        }),
    );
}
