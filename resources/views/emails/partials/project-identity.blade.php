@php
$showName ??= true;
$hasDomain = filled($projectDomain ?? null);
$showDomain = $hasDomain && (! $showName || Str::lower($projectDomain) !== Str::lower($projectName));
$faviconUrl = 'https://t3.gstatic.com/faviconV2?client=SOCIAL&type=FAVICON&fallback_opts=TYPE,SIZE,URL&url=http://'.($projectDomain ?? '').'&size=32';
@endphp
@if($hasDomain)
<img src="{{ $faviconUrl }}" width="16" height="16" alt="" style="width:16px;height:16px;vertical-align:-2px;margin-right:6px;border-radius:3px">
@endif
@if($showName)
<b>{{ $projectName }}</b>
@endif
@if($showName && $showDomain)
<span style="color:#a0aec0">&middot;</span>
@endif
@if($showDomain)
<a href="https://{{ $projectDomain }}" target="_blank" style="color:#718096;text-decoration:none;overflow-wrap:anywhere">{{ $projectDomain }}</a>
@endif
