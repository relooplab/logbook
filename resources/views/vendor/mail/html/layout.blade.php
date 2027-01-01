<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="id">
<head>
<title>{{ config('app.name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<meta name="x-apple-disable-message-reformatting">
<style>
@media only screen and (max-width: 640px) {
.wrapper-cell {
padding: 16px 12px 24px !important;
}

.inner-body {
width: 100% !important;
}

.footer {
width: 100% !important;
}

.email-header {
padding: 16px 22px !important;
}

.content-cell {
padding: 24px 22px 26px !important;
}

.button-wrap {
width: 100% !important;
}

.button-cell {
width: 100% !important;
}

.button {
display: block !important;
text-align: center !important;
width: 100% !important;
}

.detail-label,
.detail-value {
display: block !important;
padding-right: 0 !important;
width: 100% !important;
}

.detail-label {
border-top: 1px solid #eef0f3;
padding-bottom: 0 !important;
padding-top: 9px !important;
}

.detail-row-first .detail-label {
border-top: 0;
padding-top: 0 !important;
}

.detail-value {
border-top: 0 !important;
padding-top: 0 !important;
}
}
</style>
{!! $head ?? '' !!}
</head>
<body>
{!! $preheader ?? '' !!}

<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="wrapper-cell" align="center">
<table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<!-- Email Body -->
<tr>
<td class="body" width="100%" cellpadding="0" cellspacing="0">
<table class="inner-body" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}
<!-- Body content -->
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
