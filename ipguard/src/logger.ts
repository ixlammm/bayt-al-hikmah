export interface Logger {
	info(message: string): void;
	warn(message: string): void;
	error(message: string): void;
}

export function createLogger(scope = 'ipguard'): Logger {
	const line = (level: string, message: string) =>
		console.log(`${new Date().toISOString()} ${level} ${scope} ${message}`);
	return {
		info: (message) => line('info', message),
		warn: (message) => line('warn', message),
		error: (message) => line('error', message)
	};
}

export const silentLogger: Logger = {
	info: () => {},
	warn: () => {},
	error: () => {}
};
