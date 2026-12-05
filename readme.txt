=== Businora - AI Post Image Generator ===
Contributors: businora
Tags: ai image generator, featured image, openai, gemini, ai
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI image generator for WordPress. Create featured images and inline blog images from your post content with OpenAI or Google Gemini.

== Description ==

**Businora turns your existing blog posts into on-brand AI images, in a few clicks.**

Pick a post, and Businora reads its title and headings, suggests an image concept for the featured image and for each section, and generates the images with OpenAI or Google Gemini. You review every image before anything is saved. Approved images go straight into your Media Library with alt text and SEO-friendly file names, the featured image is set for you, and inline images are placed under the matching headings as native block editor Image blocks.

No more hunting for stock photos, no more posts without images, no more manual uploading and resizing.

= Who is it for? =

* **Bloggers and content creators** who want a unique image for every post.
* **Content marketers and SEO teams** who need featured images and section images at scale.
* **Agencies and site owners** who want consistent, on-brand visuals across many posts.

= Key features =

* **AI featured image generator** – create a featured image for any existing post and set it as the post thumbnail automatically.
* **Inline images for every section** – generate images for your H2 or H3 sections and insert them directly below the matching heading.
* **Smart concepts from your content** – Businora analyses the post and suggests an image idea for each image. Edit any concept before generating.
* **Review before you save** – preview every image, regenerate it with your own prompt, or discard it. Nothing is added to your site until you approve it.
* **Alt text and SEO-friendly file names** – images are saved with descriptive alt text and file names based on your post slug, which helps image SEO and accessibility.
* **Brand Kit** – set your style, brand colours, mood, composition, target audience and visual notes once, and every image follows them.
* **Text-in-image control** – choose whether images may contain text.
* **Aspect ratios and formats** – choose separate aspect ratios for featured and inline images, and save as WebP, JPEG or PNG.
* **Generation history** – see every generated image, filter by type, status or date, and remove old records.
* **Works with the block editor** – inline images are inserted as standard Image blocks you can edit like any other block.

= How it works =

1. Open **Businora** in your WordPress admin and choose an existing post.
2. Review the suggested image concepts for the featured image and each section, and adjust them if you like.
3. Generate previews, regenerate any image with a custom prompt, and keep the ones you like.
4. Click save: images are added to the Media Library, the featured image is set, and inline images are placed under their headings.
5. Review the post and publish.

= Plans =

* **Free** – generate unlimited images with your own OpenAI or Google Gemini API key. You pay the provider directly for your usage.
* **Free trial images** – eligible live websites get three managed trial images, no API key needed.
* **Pro** – managed image generation without your own API key, with 200 managed generations per month.

= Supported AI providers =

* **OpenAI** image models available to your account (for example GPT Image and DALL·E 3).
* **Google Gemini** image models available to your account (Imagen).

Available models depend on your provider account. Provider usage and charges are governed by the provider you choose.

== Installation ==

1. In your WordPress admin, go to **Plugins > Add New**, search for **Businora AI Post Image Generator**, then click **Install Now** and **Activate**.
2. Open **Businora** in the admin menu.
3. Go to **Account & Billing** to create a free account or log in, then connect your site.
4. In **Settings**, choose OpenAI or Google Gemini and add your API key (or use your managed trial or Pro plan).
5. Optional: set your style and colours in **Brand Kit**.
6. Go to the **Dashboard**, click **Generate Images**, and choose a post.

== Frequently Asked Questions ==

= How do I generate a featured image with AI in WordPress? =

Install and activate Businora, connect your account, add your OpenAI or Google Gemini API key in Settings, then open the Businora dashboard, choose a post and click Generate Images. Approve the featured image preview and Businora sets it as the post's featured image.

= Is Businora free? =

Yes. The Free plan lets you generate unlimited images with your own OpenAI or Google Gemini API key; you only pay the provider for what you use. Eligible live websites also get three free managed trial images. The Pro plan adds managed generation without your own API key.

= Do I need my own API key? =

On the Free plan, yes, after the three trial images. On the Pro plan, no. Local and staging sites always need your own API key.

= Which AI image models are supported? =

OpenAI image models (such as GPT Image and DALL·E 3) and Google Gemini image models (Imagen) that are available to your provider account.

= Can I add AI images inside my blog posts, not just the featured image? =

Yes. Businora generates inline images for your post sections and inserts each one below its matching H2 or H3 heading as a block editor Image block.

= Does Businora add alt text to the images? =

Yes. Every saved image gets descriptive alt text based on its heading or the post title, and a file name based on your post slug.

= Can I edit or regenerate an image before saving it? =

Yes. You can edit each concept before generation, regenerate any preview with your own prompt, and delete previews you don't want. Only the images you approve are saved.

= Will the images match my brand? =

Use the Brand Kit to set your style, colours, mood, composition, audience and notes. Businora applies these settings to every image it generates.

= Where are the generated images stored? =

In your WordPress Media Library, attached to the post, like any image you upload yourself.

= Which image formats can I choose? =

WebP, JPEG or PNG, set in the Brand Kit. Your server's image support can affect the final format.

= Does it work with the classic editor? =

Featured images work with any editor. Inline images are inserted as block editor Image blocks; in the classic editor they appear as regular images in the post content.

== Screenshots ==

1. Dashboard: overview of your posts, image coverage and plan usage.
2. Choosing a post: pick any existing post to generate images for.
3. AI processing: the post is analysed and image concepts are prepared.
4. Featured image preview: review, regenerate with a custom prompt, and approve before saving.
5. Inline image preview: review and approve an image for each section of the post.
6. Example featured image generated for a blog post.
7. Example inline image placed inside a post section.
8. Generation History: every generated image with filters.
9. Brand Kit: style, colours, mood, composition and output settings.
10. Settings: choose OpenAI or Google Gemini and connect your API key.
11. Account & Billing: your plan, usage and the optional Pro upgrade.
12. Help & Support: guides and how to get help.

== External services ==

This plugin connects to the Businora AI Image Engine. The plugin itself never contacts OpenAI, Google or Freemius directly.

When you generate images, verify an API key, or load the model list, the plugin sends the data needed for that request to the Businora AI Image Engine. This can include the post title, post content, selected concept, image and Brand Kit settings, provider choice, your site URL, and, if you added one, your provider API key. The API key is encrypted with a per-site secret before it is sent, is used only to fulfil your request, and is kept by the Businora service only in encrypted form while a queued generation job is being processed. Businora also stores your account entitlement, trial and managed-credit usage, generation records, and Brand Kit profile so these settings can be synchronized across connected sites. Generated images are then downloaded from the URL returned by the service and saved to your Media Library.

= Businora AI Image Engine =

* Service: https://businora.com/ai-image-generator/
* Purpose: Processes Businora account, license, trial, API-key verification, model list, and image-generation requests.
* Privacy Policy: https://businora.com/ai-image-generator/privacy-policy/
* Terms of Service: https://businora.com/ai-image-generator/terms-of-service/

= AI providers used by the Businora service =

To create images, the Businora AI Image Engine forwards your request to the provider you choose in Settings, using your own API key or, on a managed trial or Pro plan, Businora's key. Use of these providers is subject to their terms:

* OpenAI: Privacy Policy https://openai.com/policies/privacy-policy/ – Terms https://openai.com/policies/terms-of-use/
* Google Gemini: Privacy Policy https://policies.google.com/privacy – Terms https://ai.google.dev/gemini-api/terms

= Freemius (payments for the optional Pro plan) =

Payments for the optional Pro plan are processed by Freemius. Nothing is sent to Freemius unless you click "Upgrade" or "Manage Billing" on the Account page. When you click "Upgrade", the plugin asks the Businora service for a checkout link, and your browser opens the Freemius checkout page with your Businora account email filled in. Payment details are entered on the Freemius page and are never sent to this plugin or to the Businora service. When you click "Manage Billing", your browser opens the Freemius customer portal, where you can view invoices or cancel. The Businora service then receives your license status from Freemius to activate or end Pro access.

* Service: https://freemius.com/
* Terms of Service: https://freemius.com/terms/
* Privacy Policy: https://freemius.com/privacy/

== Changelog ==

= 1.0.0 =
* Initial release.
* AI featured images and inline section images for existing posts, with OpenAI or Google Gemini.
* AI-suggested image concepts, preview, custom-prompt regeneration and approval before saving.
* Automatic alt text, SEO-friendly file names and block editor Image blocks.
* Brand Kit, aspect ratios, WebP/JPEG/PNG output and generation history.
* Secure site connection with encrypted API key handling.
* Optional Pro plan with checkout and billing portal powered by Freemius.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
