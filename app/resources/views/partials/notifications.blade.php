@if($notifications->isNotEmpty())
<section class="card panel" style="margin-bottom:18px"><div class="section-head"><div><h2>Notifikasi</h2><p>{{ $notifications->count() }} belum dibaca.</p></div><form method="post" action="{{ route('notifications.read-all') }}">@csrf<button class="btn secondary sm">Tandai semua dibaca</button></form></div>
<div class="list">@foreach($notifications as $notification)<a class="list-item" href="{{ route('notifications.read',$notification->id) }}"><div class="list-icon">!</div><div class="list-main"><strong>{{ $notification->data['title'] }}</strong><small>{{ $notification->data['body'] }}</small></div><span class="badge blue">{{ $notification->created_at->diffForHumans() }}</span></a>@endforeach</div></section>
@endif
