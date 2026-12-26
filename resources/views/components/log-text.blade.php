@props(['message','query'=>''])
@php
    $needle=trim($query,'" ');
    $parts=preg_split('~('.($needle!==''?preg_quote($needle,'~').'|':'').'https?://[^\s<>]+|\b(?:\d{1,3}\.){3}\d{1,3}\b|\d{4}-\d\d-\d\d(?:[T ]\d\d:\d\d:\d\d)?|\b\w*(?:Exception|Error)\b)~iu',$message,-1,PREG_SPLIT_DELIM_CAPTURE);
@endphp
@foreach($parts?:[$message] as $part)@if($loop->index%2===0){{ $part }}@elseif(mb_strtolower($part)===mb_strtolower($needle))<mark>{{ $part }}</mark>@else<span class="lv-token {{ preg_match('/(exception|error)$/i',$part)?'fault':'' }}">{{ $part }}</span>@endif@endforeach
