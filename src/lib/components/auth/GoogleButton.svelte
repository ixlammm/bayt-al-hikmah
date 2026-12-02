<script lang="ts">
	import Button from '#lib/base/Button.svelte';
	import Spinner from '#lib/base/Spinner.svelte';

	let {
		label,
		loading = false,
		disabled = false,
		onclick
	}: {
		label: string;
		loading?: boolean;
		disabled?: boolean;
		onclick?: (event: MouseEvent) => void;
	} = $props();
</script>

<Button
	type="button"
	variant="outline"
	shape="rounded"
	fullWidth
	disabled={disabled || loading}
	aria-busy={loading}
	{onclick}
>
	{#if loading}
		<Spinner size="sm" />
	{:else}
		<svg viewBox="0 0 24 24" class="h-5 w-5" aria-hidden="true" focusable="false">
			<path
				fill="#4285F4"
				d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47a5.54 5.54 0 0 1-2.4 3.63v3.02h3.86c2.26-2.09 3.56-5.17 3.56-8.89Z"
			/>
			<path
				fill="#34A853"
				d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3.02c-1.08.72-2.45 1.15-4.07 1.15-3.13 0-5.78-2.11-6.73-4.96H1.29v3.12A11.99 11.99 0 0 0 12 24Z"
			/>
			<path
				fill="#FBBC05"
				d="M5.27 14.26a7.2 7.2 0 0 1 0-4.52V6.62H1.29a12.01 12.01 0 0 0 0 10.76l3.98-3.12Z"
			/>
			<path
				fill="#EA4335"
				d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.7 0 3.99 2.47 1.29 6.62l3.98 3.12C6.22 6.86 8.87 4.75 12 4.75Z"
			/>
		</svg>
	{/if}
	<span>{label}</span>
</Button>
