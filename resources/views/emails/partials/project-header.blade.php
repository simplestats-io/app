{{-- Raw HTML inside a Markdown mail: a blank line in here would end the HTML block. --}}
@php
$hasDomain = filled($projectDomain);
$showDomain = $hasDomain && Str::lower($projectDomain) !== Str::lower($projectName);
$faviconUrl = 'https://t3.gstatic.com/faviconV2?client=SOCIAL&type=FAVICON&fallback_opts=TYPE,SIZE,URL&url=http://'.$projectDomain.'&size=32';
@endphp
<p style="margin:0 0 24px;text-align:center"><img src="{{ asset('images/undraw/'.$image) }}" height="200" alt="" style="height:200px;width:auto;max-width:100%"></p>
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="width:100%;margin:0 0 24px;border-bottom:1px solid #e8e5ef">
<tr>
@if($hasDomain)
<td width="28" style="width:28px;padding:0 0 14px;line-height:20px"><img src="{{ $faviconUrl }}" width="20" height="20" alt="" style="display:block;width:20px;height:20px;border-radius:4px"></td>
@endif
<td style="padding:0 12px 14px 0;color:#3d4852;font-size:15px;line-height:20px"><b>{{ Str::squish($projectName) }}</b></td>
@if($showDomain)
<td align="right" style="padding:0 0 14px;font-size:14px;line-height:20px;text-align:right;overflow-wrap:anywhere"><a href="https://{{ $projectDomain }}" target="_blank" style="color:#718096;text-decoration:none">{{ $projectDomain }}</a></td>
@endif
</tr>
</table>
<h1 style="margin:0 0 4px">{{ $title }}</h1>
@if(filled($subtitle))
<p style="margin:0 0 20px;font-size:15px">{{ $subtitle }}</p>
@endif
