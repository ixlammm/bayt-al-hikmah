<script lang="ts">
	import { cn } from './utils';

	let {
		value = $bindable(''),
		name,
		id,
		placeholder,
		rows = 4,
		required = false,
		disabled = false,
		invalid = false,
		class: className
	}: {
		value?: string;
		name?: string;
		id?: string;
		placeholder?: string;
		rows?: number;
		required?: boolean;
		disabled?: boolean;
		invalid?: boolean;
		class?: string;
	} = $props();
</script>

<textarea
	bind:value
	{name}
	{id}
	{placeholder}
	{rows}
	{required}
	{disabled}
	aria-invalid={invalid || undefined}
	class={cn(
		'w-full resize-y rounded-lg border bg-white px-3 py-2.5 text-sm text-ink transition-colors outline-none',
		'placeholder:text-muted focus:border-primary focus:ring-2 focus:ring-primary/20',
		'disabled:cursor-not-allowed disabled:bg-surface disabled:text-muted',
		invalid ? 'border-sale' : 'border-line',
		className
	)}
></textarea>
