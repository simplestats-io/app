---
title: "How to Track UTM Parameters in Laravel (and See Which Campaign Pays)"
slug: "how-to-track-utm-parameters-laravel"
date: "2026-12-22"
excerpt: "UTM parameters tell you where a visitor came from, but only if you keep them until that visitor signs up and pays. Here's how to capture utm_source, utm_campaign and friends in Laravel yourself, where the DIY approach gets tricky, and how to get revenue per campaign without building it."
tags:
  - Laravel
  - Attribution
  - Marketing
published: true
author_id: 1
---

You put `?utm_source=newsletter&utm_campaign=black-friday` on every link of your newsletter. A week later the question comes up: how many signups did that newsletter bring? And how much revenue?

If your Laravel app doesn't store those parameters anywhere, the honest answer is "no idea". The UTM codes were in the URL of the first request, and then they were gone.

This post shows how to keep them: first the do-it-yourself way in a few lines of Laravel, then where that approach gets tricky, and finally how SimpleStats handles it for you, all the way to revenue per campaign.

---

## The Five UTM Parameters

UTM parameters are plain query string values. Nothing tracks them automatically, they only describe the link:

| Parameter | Answers | Example |
|---|---|---|
| `utm_source` | Who sent the visitor? | `newsletter`, `google`, `twitter` |
| `utm_medium` | Through which channel type? | `email`, `cpc`, `social` |
| `utm_campaign` | For which campaign? | `black-friday`, `launch-2027` |
| `utm_term` | Which paid keyword? | `laravel analytics` |
| `utm_content` | Which variant of the link or ad? | `header-button`, `video-ad` |

A full link looks like this:

```
https://yourapp.com/pricing?utm_source=newsletter&utm_medium=email&utm_campaign=black-friday
```

Two rules save you a lot of pain later:

- **Pick one spelling and stick to it.** `Newsletter`, `newsletter` and `news-letter` end up as three sources in most reports.
- **Keep `utm_medium` to a short, fixed list** like `email`, `cpc`, `social`, `affiliate`. The source and campaign can vary, the medium groups them.

## The DIY Way: Capture UTMs in a Middleware

The first request is the only one that carries the parameters, so you have to grab them there and keep them in the session until the visitor signs up.

A small middleware does that:

```php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CaptureUtmParameters
{
    private const KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->has('utm') && $request->hasAny(self::KEYS)) {
            $request->session()->put('utm', $request->only(self::KEYS));
        }

        return $next($request);
    }
}
```

Register it in the `web` middleware group, add a JSON `utm` column to your `users` table, and store the values when the account is created:

```php
$user = User::create([
    'name' => $input['name'],
    'email' => $input['email'],
    'password' => Hash::make($input['password']),
    'utm' => session('utm'),
]);
```

The `has('utm')` check keeps the first campaign a visitor came from. If you'd rather credit the last one, drop that check.

Now every user knows their campaign, and a quick query answers "how many signups did the newsletter bring?":

```php
User::query()
    ->where('utm->utm_source', 'newsletter')
    ->where('created_at', '>=', now()->subDays(30))
    ->count();
```

For a side project, that's often enough.

## Where the DIY Approach Gets Tricky

The middleware is the easy part. The questions you actually want answered need more:

1. **Conversion rate needs visitors, too.** 40 signups from the newsletter is great if 400 people clicked, and bad if 20,000 did. So you also have to count visitors per source, and filter out bots while you're at it.
2. **Revenue lives somewhere else.** Payments come in days or months later, through Stripe, Paddle or a webhook. To get revenue per campaign, every payment has to be joined back to the user and their stored UTM codes, refunds included.
3. **Not every visitor has UTMs.** Most traffic comes without them: Google search, a link in a forum, a Reddit post. That's the referrer, which you'd capture and clean up separately (and never your own domain).
4. **Cached pages skip your middleware.** If a page cache or CDN serves your landing page, the UTM request may never reach Laravel.
5. **Reports are on you.** Signups per campaign per week, revenue per source, comparison to last month: every one of them is a query, and then a chart.

None of this is hard on its own. Together, it's a small analytics product you have to build and maintain next to your actual one.

## The SimpleStats Way: Install, Done

SimpleStats does exactly this for Laravel apps, server-side, through a Composer package:

```bash
composer require simplestats-io/laravel-client
```

From then on, every visitor is tracked with their UTM parameters and referrer. When that visitor registers, the registration is linked to the visit that brought them in, and every later payment of that user is credited to the same source and campaign.

The parameters are configurable in `config/simplestats-client.php`. The defaults already cover the standard UTMs plus a few common aliases:

```php
'tracking_codes' => [
    'source' => ['utm_source', 'ref'],
    'medium' => ['utm_medium', 'adGroup', 'adGroupId'],
    'campaign' => ['utm_campaign'],
    'term' => ['utm_term'],
    'content' => ['utm_content'],
],
```

Running an affiliate program with `?via=partner-name` links? Add `via` to `source`, and affiliates show up as sources with their own signups and revenue. All details are in the [tracking codes docs](/docs/tracking-codes.html).

Because it runs on your server, ad blockers can't drop the visit, and no cookie banner is needed: visitors are counted with a daily rotating hash, and IPs are never stored.

## What You Get Per Source and Campaign

In the dashboard you can break every number down by source, medium, campaign, term, content or referrer:

- **Visitors, registrations and conversion rate**, so you see which channel converts, not just which one sends traffic
- **Revenue, ARPU and paying users** per campaign
- **Retention per channel**, to see which campaign brings users who stay (more in [Laravel Retention Analytics](/blog/laravel-retention-analytics))

Group several `utm_campaign` values into one campaign and enter what you spent on it, and you get ROAS, CAC and profit per campaign. That's covered in [Marketing ROI for Laravel](/blog/marketing-roi-for-laravel).

And the traffic without UTMs? It shows up by referrer, and if you connect Google Search Console, even by [the keywords people searched for](/blog/google-search-keywords-laravel-analytics).

---

## Summary

- UTM parameters only exist on the first request, so capture them there and carry them to the signup.
- A middleware plus a `utm` column on `users` is enough to count signups per campaign.
- Conversion rates, revenue per campaign and clean reports need visitors, payments and referrers, too, and that's where the DIY version grows into a project.
- [SimpleStats](/) tracks all of it server-side in your Laravel app, from the first visit to the last payment.

[Start for free](/register) and see which of your campaigns actually pays off.
