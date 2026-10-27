@switch($name)
@case('home')<svg viewBox="0 0 24 24"><path d="M3 11 12 4l9 7v9h-6v-6H9v6H3z"/></svg>@break
@case('users')<svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6.5 6.5 0 0 1 3.5 6"/></svg>@break
@case('settings')<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19 13.5v-3l2-1.5-2-3.5-2.5 1A8 8 0 0 0 14 5l-.5-3h-4L9 5a8 8 0 0 0-2.5 1.5l-2.5-1L2 9l2 1.5v3L2 15l2 3.5 2.5-1A8 8 0 0 0 9 19l.5 3h4l.5-3a8 8 0 0 0 2.5-1.5l2.5 1 2-3.5z"/></svg>@break
@case('chat')<svg viewBox="0 0 24 24"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>@break
@case('trend')<svg viewBox="0 0 24 24"><path d="M3 12h4l3-8 4 16 3-8h4"/></svg>@break
@case('chart')<svg viewBox="0 0 24 24"><path d="M5 20V10M12 20V4M19 20v-7"/></svg>@break
@case('task')<svg viewBox="0 0 24 24"><path d="M9 4h6l1 2h3v14H5V6h3l1-2zM9 12l2 2 4-4"/></svg>@break
@case('book')<svg viewBox="0 0 24 24"><path d="M4 5h7a2 2 0 0 1 2 2v12a2 2 0 0 0-2-2H4V5zM20 5h-5a2 2 0 0 0-2 2v12a2 2 0 0 1 2-2h5V5z"/></svg>@break
@case('spark')<svg viewBox="0 0 24 24"><path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/></svg>@break
@endswitch
