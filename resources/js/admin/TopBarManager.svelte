<script lang="ts">
	import { onMount } from 'svelte';
	import { ApiError, apiGet, apiPut } from './api';
	import { t } from './i18n';
	import { inlinePreview, plainPreview } from './preview';
	import MessageEditor from './MessageEditor.svelte';

	let { dataUrl, saveUrl }: { dataUrl: string; saveUrl: string } = $props();

	type Message = { uid: string; markdown: string; is_active: boolean };
	type PayloadMessage = { markdown: string; is_active: boolean };
	type DataResponse = { messages: PayloadMessage[]; saved_at?: string };

	let sequence = 0;
	const uid = () => `message-${++sequence}`;

	let messages = $state<Message[]>([]);
	let selectedUid = $state<string | null>(null);
	let loading = $state(true);
	let saving = $state(false);
	let dirty = $state(false);
	let savedAt = $state<string | null>(null);
	let error = $state<string | null>(null);

	const selected = $derived(messages.find((message) => message.uid === selectedUid) ?? null);
	const previewHtml = $derived(selected ? inlinePreview(selected.markdown) : '');

	onMount(load);

	async function load(): Promise<void> {
		loading = true;
		error = null;

		try {
			const data = await apiGet<DataResponse>(dataUrl);
			messages = fromPayload(data.messages);
			selectedUid = messages[0]?.uid ?? null;
			dirty = false;
			savedAt = null;
		} catch (cause) {
			error = cause instanceof ApiError ? cause.first : t('topbar.loadFailed');
		} finally {
			loading = false;
		}
	}

	function fromPayload(payload: PayloadMessage[]): Message[] {
		return payload.map((message) => ({
			uid: uid(),
			markdown: message.markdown,
			is_active: message.is_active
		}));
	}

	function markDirty(): void {
		dirty = true;
		savedAt = null;
	}

	function addMessage(): void {
		const message: Message = { uid: uid(), markdown: '', is_active: true };

		messages.push(message);
		selectedUid = message.uid;
		markDirty();
	}

	function selectMessage(message: Message): void {
		selectedUid = message.uid;
	}

	function removeMessage(message: Message): void {
		if (!window.confirm(t('topbar.delete'))) {
			return;
		}

		messages = messages.filter((candidate) => candidate.uid !== message.uid);

		if (selectedUid === message.uid) {
			selectedUid = messages[0]?.uid ?? null;
		}

		markDirty();
	}

	function moveMessage(message: Message, direction: -1 | 1): void {
		const index = messages.findIndex((candidate) => candidate.uid === message.uid);
		const target = index + direction;

		if (index < 0 || target < 0 || target >= messages.length) {
			return;
		}

		const [moved] = messages.splice(index, 1);
		messages.splice(target, 0, moved);
		markDirty();
	}

	function toggleActive(message: Message): void {
		message.is_active = !message.is_active;
		markDirty();
	}

	function updateMarkdown(markdown: string): void {
		if (selected && selected.markdown !== markdown) {
			selected.markdown = markdown;
			markDirty();
		}
	}

	async function save(): Promise<void> {
		if (saving) return;

		const empty = messages.find((message) => message.markdown.trim() === '');

		if (empty) {
			selectedUid = empty.uid;
			error = t('topbar.emptyMessage');
			return;
		}

		saving = true;
		error = null;

		try {
			const data = await apiPut<DataResponse>(saveUrl, {
				messages: messages.map((message) => ({
					markdown: message.markdown,
					is_active: message.is_active
				}))
			});

			messages = fromPayload(data.messages);
			selectedUid = messages[0]?.uid ?? null;
			dirty = false;
			savedAt = data.saved_at ?? new Date().toISOString();
		} catch (cause) {
			error = cause instanceof ApiError ? cause.first : t('topbar.saveFailed');
		} finally {
			saving = false;
		}
	}

	function discard(): void {
		if (dirty && !window.confirm(t('common.discard') + '?')) {
			return;
		}

		load();
	}

	$effect(() => {
		if (!dirty) return;

		const handler = (event: BeforeUnloadEvent) => {
			event.preventDefault();
			event.returnValue = '';
		};

		window.addEventListener('beforeunload', handler);

		return () => window.removeEventListener('beforeunload', handler);
	});
</script>

{#if loading}
	<div class="manager-loading">{t('topbar.loading')}</div>
{:else}
	{#if error}
		<div class="alert alert-error manager-error" role="alert">{error}</div>
	{/if}

	<div class="manager-toolbar">
		<button type="button" class="btn btn-primary" onclick={save} disabled={saving || !dirty}>
			{saving ? t('common.saving') : t('common.save')}
		</button>
		<button type="button" class="btn btn-secondary" onclick={addMessage}>+ {t('topbar.add')}</button>
		{#if dirty}
			<span class="manager-status">{t('common.unsaved')}</span>
		{:else if savedAt}
			<span class="manager-status">{t('common.saved')}</span>
		{/if}
		<button type="button" class="btn btn-ghost btn-sm" onclick={discard} disabled={saving || !dirty}>
			{t('common.discard')}
		</button>
	</div>

	<div class="topbar-layout">
		<aside class="manager-card">
			<h2>{t('topbar.title')}</h2>
			<p class="muted">{t('topbar.listHelp')}</p>

			<ul class="message-list">
				{#each messages as message, index (message.uid)}
					<li>
						<div
							class="message-row"
							class:is-selected={message.uid === selectedUid}
							role="button"
							tabindex="0"
							onclick={() => selectMessage(message)}
							onkeydown={(event) => {
								if (event.key === 'Enter' || event.key === ' ') {
									event.preventDefault();
									selectMessage(message);
								}
							}}
						>
							<div class="message-row-main">
								<div class="message-row-text" dir="auto">
									{plainPreview(message.markdown) || t('topbar.untitled')}
								</div>
								<div class="message-row-meta">
									<span class="badge" class:badge-muted={!message.is_active}>
										{message.is_active ? t('topbar.active') : t('topbar.inactive')}
									</span>
									<span>#{index + 1}</span>
								</div>
							</div>
							<div class="message-row-tools" onclick={(event) => event.stopPropagation()}>
								<button type="button" title={t('common.moveUp')} onclick={() => moveMessage(message, -1)}>↑</button>
								<button type="button" title={t('common.moveDown')} onclick={() => moveMessage(message, 1)}>↓</button>
								<button
									type="button"
									class="danger"
									title={t('common.delete')}
									onclick={() => removeMessage(message)}
								>
									✕
								</button>
							</div>
						</div>
					</li>
				{:else}
					<li class="empty-state">{t('topbar.empty')}</li>
				{/each}
			</ul>
		</aside>

		<div>
			{#if selected}
				<div class="manager-card message-editor-card">
					<div class="message-options" style="margin: 0 0 12px">
						<label class="checkbox">
							<input
								type="checkbox"
								checked={selected.is_active}
								onchange={() => toggleActive(selected)}
							/>
							{t('topbar.showOnSite')}
						</label>
						<span class="muted">{t('topbar.formatHint')}</span>
					</div>

					{#key selected.uid}
						<MessageEditor
							initial={selected.markdown}
							placeholder={t('topbar.placeholder')}
							onchange={updateMarkdown}
						/>
					{/key}

					<div class="message-preview">
						<p class="message-preview-label">{t('topbar.preview')}</p>
						<div class="site-preview">
							<div class="site-preview-bar" dir="rtl">
								{#if previewHtml}
									{@html previewHtml}
								{:else}
									<span class="muted">{t('topbar.previewEmpty')}</span>
								{/if}
							</div>
						</div>
					</div>
				</div>
			{:else}
				<div class="manager-card empty-state">{t('topbar.select')}</div>
			{/if}
		</div>
	</div>
{/if}
