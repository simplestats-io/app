{{-- Raw HTML because a Markdown table needs a header row. Values are squished: a blank line would end the HTML block and parse visitor supplied text as Markdown. --}}
@php
$rows = collect($statsTypes)
    ->mapWithKeys(fn (array $statsType): array => [
        (string) str($statsType['title'])->singular() => $statsPerson?->stats['stats'.ucfirst(Str::camel($statsType['type']))]['name'] ?? null,
    ])
    ->prepend($userId, 'User ID')
    ->filter(fn ($value): bool => filled($value));
@endphp
@if($rows->isNotEmpty())
<table width="100%" cellpadding="0" cellspacing="0" style="width:100%;margin:0 0 24px;border-bottom:1px solid #edeff2">
@foreach($rows as $label => $value)
<tr>
<td style="padding:9px 12px 9px 0;border-top:1px solid #edeff2;font-size:15px;line-height:20px;white-space:nowrap;vertical-align:top">{{ $label }}</td> <td align="right" style="padding:9px 0;border-top:1px solid #edeff2;color:#3d4852;font-size:15px;line-height:20px;text-align:right;overflow-wrap:anywhere">{{ Str::squish($value) }}</td>
</tr>
@endforeach
</table>
@endif
