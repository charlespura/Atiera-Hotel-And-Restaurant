{!! $module !!}{!! $needsAction ? ' - '.__('Action needed') : '' !!}

{!! $title !!}

{!! __('Hi :name,', ['name' => $name]) !!}

{!! $body !!}

{!! $label !!}: {!! $openUrl !!}

{!! $date !!}
{!! __('All notifications') !!}: {!! $allUrl !!}

--
{!! __('This is an automatic message from :app. Please do not reply. To change your emails, open Settings → Notification Preferences.', ['app' => $appName]) !!}
