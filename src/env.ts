import { defineEnvVars } from '@sveltejs/kit/env';

export const variables = defineEnvVars({
	API_URL: {
		description: 'Base URL of the Laravel backend that serves /api/site and the /admin panel.',
		schema: (value) => (value ? value.replace(/\/$/, '') : 'http://localhost:8000')
	}
});
