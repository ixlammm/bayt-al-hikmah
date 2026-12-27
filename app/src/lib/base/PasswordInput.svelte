<script lang="ts">
	import Eye from '@lucide/svelte/icons/eye';
	import EyeOff from '@lucide/svelte/icons/eye-off';
	import Input from './Input.svelte';
	import { t } from '#lib/i18n';

	let {
		value = $bindable(''),
		id,
		name,
		placeholder,
		autocomplete = 'current-password',
		required = false,
		invalid = false,
		class: className
	}: {
		value?: string;
		id?: string;
		name?: string;
		placeholder?: string;
		autocomplete?: 'current-password' | 'new-password';
		required?: boolean;
		invalid?: boolean;
		class?: string;
	} = $props();

	let visible = $state(false);
</script>

<Input
	bind:value
	type={visible ? 'text' : 'password'}
	{id}
	{name}
	{placeholder}
	{autocomplete}
	{required}
	{invalid}
	class={className}
>
	{#snippet trailing()}
		<button
			type="button"
			class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-md text-muted hover:bg-surface hover:text-ink"
			aria-label={visible ? t('base.auth.hidePassword') : t('base.auth.showPassword')}
			onclick={() => (visible = !visible)}
		>
			{#if visible}
				<EyeOff class="h-4 w-4" aria-hidden="true" />
			{:else}
				<Eye class="h-4 w-4" aria-hidden="true" />
			{/if}
		</button>
	{/snippet}
</Input>
