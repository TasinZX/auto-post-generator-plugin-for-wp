=== Cerneo AI Publisher ===
Contributors: cerneo
Tags: ai, content, openai, automation, images
Requires at least: 6.0
Tested up to: 6.5
Requires PHP: 8.2
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn topics into published WordPress posts with OpenAI — content, images, and SEO, fully automatic.

== Description ==

Cerneo AI Publisher does one thing well: you type article topics (or let it suggest them), and it plans, writes, illustrates, and publishes complete posts using your OpenAI API key.

**How it works**

1. Enter one or more topics on the Cerneo AI screen — or click "Suggest topics" and let AI propose them from your site's subject.
2. Each article moves through a five-step pipeline in the background: Plan → Write → Format → Images → Publish. You watch live progress on the same screen.
3. The finished post is published automatically (or saved as a draft if you prefer) with a featured image, inline images, SEO meta, and FAQ schema.

**Built to be trusted**

* Resumable pipeline — a timeout or crash never repeats a paid API call or duplicates a post.
* Monthly budget cap — generation pauses before you overspend, and every job shows its exact cost.
* Fact-safety prompts — the model is instructed never to invent prices, statistics, or citations.
* Encrypted key storage — your API key is encrypted at rest and never sent to the browser.
* Plays nicely with Yoast and Rank Math — SEO meta is written to their fields when they're active.

== Installation ==

1. Requirements: WordPress 6.0+, PHP 8.2+, and the mbstring, json, and openssl extensions.
2. Upload the plugin to `/wp-content/plugins/` or install the zip through the admin, then activate it.
3. Open **Cerneo AI → Settings**, paste your OpenAI API key, and pick a writing model and an image model.
4. Tell Cerneo what your site is about, choose Publish or Draft mode, set a monthly budget — done.

For production, you can define the key in `wp-config.php` instead of the database:

`define( 'CERNEO_OPENAI_API_KEY', 'sk-...' );`

When defined, the constant overrides and disables the database key field.

== Frequently Asked Questions ==

= Which AI provider does it use? =

OpenAI. You bring your own API key from platform.openai.com; the plugin never proxies your content through third-party servers.

= Does it publish automatically? =

Yes, by default. Switch to "Save as draft" in Settings → Publishing if you want to review articles in the normal Posts screen first.

= What does an article cost? =

It depends on the models you choose. The Cerneo AI screen shows a per-article estimate and each job's actual cost, and the monthly budget cap stops generation before overspending.

== Changelog ==

= 2.0.0 =
* Complete redesign: one dashboard, one settings page, live generation progress.
* Simplified five-stage pipeline (fewer API calls per article).
* Inline images are now placed inside the article content.
* Topic suggestions built into the generate box.
* Removed agency-oriented complexity (profiles, topic queues, review queues, affiliate library).

= 0.1.0 =
* Initial release.
