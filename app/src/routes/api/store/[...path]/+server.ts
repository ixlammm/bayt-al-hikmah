import type { RequestHandler } from './$types';
import { proxyStore } from '#lib/server/store-proxy';

export const GET: RequestHandler = (event) => proxyStore(event, event.params.path);
export const POST: RequestHandler = (event) => proxyStore(event, event.params.path);
export const PUT: RequestHandler = (event) => proxyStore(event, event.params.path);
export const PATCH: RequestHandler = (event) => proxyStore(event, event.params.path);
export const DELETE: RequestHandler = (event) => proxyStore(event, event.params.path);
