@extends('admin.advanced.layouts.app')

@section('title', __('admin.ipguard.detail_title', ['ip' => $ip]))
@section('heading', __('admin.ipguard.detail_title', ['ip' => $ip]))
@section('subheading', __('admin.ipguard.detail_subheading'))

@section('actions')
	<a class="btn btn-secondary btn-sm" href="{{ route('admin.ipguard.index') }}">{{ __('admin.common.back') }}</a>
@endsection

@section('content')
	@php
		$utc = fn (?int $ts): string => $ts ? gmdate('Y-m-d H:i', $ts).' UTC' : '—';
		$formatRemaining = function (int $seconds): string {
			if ($seconds <= 0) return __('admin.ipguard.expired');
			$days = intdiv($seconds, 86400);
			$hours = intdiv($seconds % 86400, 3600);
			$minutes = intdiv($seconds % 3600, 60);
			if ($days > 0) return $days.'d '.$hours.'h';
			if ($hours > 0) return $hours.'h '.$minutes.'m';
			return max(1, $minutes).'m';
		};
		$sourceLabel = fn (string $source): string => match ($source) {
			'flashproxy-lite' => __('admin.ipguard.source_flashproxy'),
			'tor' => __('admin.ipguard.source_tor'),
			default => $source,
		};
		$nowSeconds = now()->timestamp;
	@endphp

	@if ($error)
		<div class="alert alert-error" role="alert">{{ $error }}</div>
	@endif

	@if ($detail)
		@php
			$allowed = (bool) ($detail['allowed'] ?? false);
			$reasons = $detail['reasons'] ?? [];
			$countryInfo = $detail['country'] ?? [];
			$asn = $detail['asn'] ?? null;
			$bad = $detail['bad'] ?? [];
			$records = $detail['records'] ?? [];
			$network = $detail['network'] ?? [];
		@endphp

		<div class="detail-grid">
			<section class="panel">
				<div class="panel-head has-border">
					<div>
						<h2 class="panel-title">{{ __('admin.ipguard.verdict') }}</h2>
						<p class="panel-desc"><span class="mono">{{ $detail['ip'] ?? $ip }}</span></p>
					</div>
					<div class="panel-actions">
						<span class="badge {{ $allowed ? 'badge-success' : 'badge-danger' }}">
							{{ $allowed ? __('admin.ipguard.allowed') : __('admin.ipguard.denied') }}
						</span>
					</div>
				</div>
				<div class="panel-body">
					<dl class="kv-list">
						<dt>{{ __('admin.ipguard.reasons') }}</dt>
						<dd>
							<div class="reason-list">
								@forelse ($reasons as $reason)
									<span class="badge badge-muted badge-no-dot mono">{{ $reason }}</span>
								@empty
									<span class="cell-sub">{{ __('admin.ipguard.none') }}</span>
								@endforelse
							</div>
						</dd>

						<dt>CF-IPCountry</dt>
						<dd>
							@if (! empty($countryInfo['cf']))
								<span class="mono">{{ $countryInfo['cf'] }}</span>
								· {{ ! empty($countryInfo['allowed']) ? __('admin.ipguard.country_allowed') : __('admin.ipguard.denied') }}
								@if (! empty($countryInfo['blockedCountries']))
									· {{ __('admin.ipguard.blocked_countries') }}: <span class="mono">{{ implode(', ', $countryInfo['blockedCountries']) }}</span>
								@endif
							@else
								<span class="cell-sub">{{ __('admin.ipguard.no_country') }}</span>
							@endif
						</dd>

						<dt>{{ __('admin.ipguard.db_country') }}</dt>
						<dd>
							@if (! empty($countryInfo['db']))
								<span class="mono">{{ $countryInfo['db'] }}</span>
								@if (! empty($countryInfo['dbName']))
									· {{ $countryInfo['dbName'] }}
								@endif
							@else
								<span class="cell-sub">{{ __('admin.ipguard.none') }}</span>
							@endif
						</dd>

						<dt>{{ __('admin.ipguard.network') }}</dt>
						<dd>
							<div class="reason-list">
								@if (! empty($network['private']))
									<span class="badge badge-success badge-no-dot">{{ __('admin.ipguard.private_network') }}</span>
								@endif
								@if (! empty($network['trustedCidr']))
									<span class="badge badge-info badge-no-dot mono">{{ __('admin.ipguard.trusted_cidr') }}: {{ $network['trustedCidr'] }}</span>
								@endif
								@if (! empty($network['trustedAsn']))
									<span class="badge badge-info badge-no-dot mono">{{ __('admin.ipguard.trusted_asn') }}: AS{{ $network['trustedAsn'] }}</span>
								@endif
								@unless (! empty($network['private']) || ! empty($network['trustedCidr']) || ! empty($network['trustedAsn']))
									<span class="badge badge-muted badge-no-dot">{{ __('admin.ipguard.public_network') }}</span>
								@endunless
							</div>
						</dd>

						<dt>{{ __('admin.ipguard.bad_sources') }}</dt>
						<dd>
							<div class="reason-list">
								@forelse ($bad as $source)
									<span class="badge {{ $source === 'tor' ? 'badge-danger' : 'badge-warning' }} badge-no-dot">{{ $sourceLabel((string) $source) }}</span>
								@empty
									<span class="cell-sub">{{ __('admin.ipguard.none') }}</span>
								@endforelse
							</div>
						</dd>

						<dt>{{ __('admin.ipguard.tor_seen_flag') }}</dt>
						<dd>
							<span class="badge {{ ! empty($detail['torSeen']) ? 'badge-danger' : 'badge-muted' }} badge-no-dot">
								{{ ! empty($detail['torSeen']) ? __('admin.ipguard.yes') : __('admin.ipguard.no') }}
							</span>
						</dd>
					</dl>

					<form method="GET" action="{{ route('admin.ipguard.show', ['ip' => $ip]) }}" class="filter-bar" style="margin-top: 16px">
						<label class="field-label" for="country-preview">{{ __('admin.ipguard.country_preview') }}</label>
						<input class="input" id="country-preview" type="text" name="country" value="{{ $country }}" placeholder="{{ __('admin.ipguard.country_placeholder') }}" maxlength="2" dir="ltr" style="width: 90px; text-transform: uppercase">
						<button type="submit" class="btn btn-secondary btn-sm">{{ __('admin.ipguard.apply') }}</button>
						@if ($country !== '')
							<a class="btn btn-ghost btn-sm" href="{{ route('admin.ipguard.show', ['ip' => $ip]) }}">{{ __('admin.ipguard.reset') }}</a>
						@endif
					</form>
					<p class="field-hint">{{ __('admin.ipguard.country_help') }}</p>
				</div>
			</section>

			<section class="panel">
				<div class="panel-head has-border">
					<div>
						<h2 class="panel-title">{{ __('admin.ipguard.asn_info') }}</h2>
						<p class="panel-desc">{{ __('admin.ipguard.asn_help') }}</p>
					</div>
				</div>
				<div class="panel-body">
					@if ($asn)
						<dl class="kv-list">
							<dt>{{ __('admin.ipguard.asn_number') }}</dt>
							<dd><span class="mono">AS{{ $asn['asn'] }}</span></dd>
							<dt>{{ __('admin.ipguard.asn_name') }}</dt>
							<dd>{{ $asn['name'] ?: '—' }}</dd>
							<dt>{{ __('admin.ipguard.asn_org') }}</dt>
							<dd>{{ $asn['org'] ?: '—' }}</dd>
							<dt>{{ __('admin.ipguard.asn_domain') }}</dt>
							<dd>{{ $asn['domain'] ?: '—' }}</dd>
							<dt>{{ __('admin.ipguard.asn_country') }}</dt>
							<dd>{{ $asn['countryCode'] ?: '—' }}</dd>
						</dl>
					@else
						<div class="cell-main">{{ __('admin.ipguard.no_asn') }}</div>
						<p class="cell-sub" style="margin: 6px 0 0">{{ __('admin.ipguard.no_asn_help') }}</p>
					@endif
				</div>
			</section>
		</div>

		<section class="panel" style="margin-top: 16px">
			<div class="panel-head has-border">
				<div>
					<h2 class="panel-title">{{ __('admin.ipguard.records') }}</h2>
					<p class="panel-desc">{{ __('admin.ipguard.records_help') }}</p>
				</div>
				<div class="panel-actions">
					<span class="chip">{{ trans_choice('admin.ipguard.record_count', count($records), ['count' => count($records)]) }}</span>
				</div>
			</div>
			<div class="panel-body flush">
				<div class="table-wrap">
					<table class="data-table">
						<thead>
							<tr>
								<th>{{ __('admin.ipguard.record_source') }}</th>
								<th>{{ __('admin.ipguard.record_status') }}</th>
								<th>{{ __('admin.ipguard.record_first_seen') }}</th>
								<th>{{ __('admin.ipguard.record_last_seen') }}</th>
								<th>{{ __('admin.ipguard.record_expires') }}</th>
								<th>{{ __('admin.ipguard.record_ttl') }}</th>
							</tr>
						</thead>
						<tbody>
							@forelse ($records as $record)
								<tr>
									<td>
										<span class="badge {{ $record['source'] === 'tor' ? 'badge-danger' : 'badge-warning' }} badge-no-dot">{{ $sourceLabel($record['source']) }}</span>
									</td>
									<td>
										<span class="badge {{ $record['active'] ? 'badge-success' : 'badge-muted' }}">
											{{ $record['active'] ? __('admin.ipguard.active') : __('admin.ipguard.expired_label') }}
										</span>
									</td>
									<td class="cell-sub">{{ $utc((int) $record['firstSeen']) }}</td>
									<td class="cell-sub">{{ $utc((int) $record['lastSeen']) }}</td>
									<td class="cell-sub">{{ $utc((int) $record['expiresAt']) }}</td>
									<td class="cell-main">{{ $record['active'] ? $formatRemaining((int) $record['expiresAt'] - $nowSeconds) : __('admin.ipguard.expired') }}</td>
								</tr>
							@empty
								<tr class="is-empty">
									<td colspan="6">
										<div class="cell-main">{{ __('admin.ipguard.no_records') }}</div>
										<div class="cell-sub">{{ __('admin.ipguard.no_records_help') }}</div>
									</td>
								</tr>
							@endforelse
						</tbody>
					</table>
				</div>
			</div>
		</section>
	@endif
@endsection
