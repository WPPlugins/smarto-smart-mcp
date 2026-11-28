=== Smart MCP – AI Chat for WordPress, Connect Claude, ChatGPT & AI Agents ===
Contributors: sshahadatgsm
Tags: ai, chat, mcp, assistant, claude
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn your WordPress site into an AI workspace. Chat with your site, or connect Claude, ChatGPT and other AI clients over MCP. Free.

== Description ==

Smart MCP turns your WordPress site into an AI workspace. It gives you a native AI chat right inside wp-admin, and it turns your site into a Model Context Protocol (MCP) server so external AI clients can work with your content and media, and read information about your plugins and themes.

The AI works through a permission-based tool registry. Every action it can take requires the appropriate WordPress capability, and actions that require approval pause until you approve them.

= Watch it in action =

Smart MCP: AI Chat for WordPress + MCP Server for Claude, ChatGPT & Cursor

https://www.youtube.com/watch?v=NRvWNPobdOo


= What you can do =

* **Chat with your site**: a chat workspace in wp-admin with streaming responses, markdown rendering and conversation history. Ask the AI to write a post, update a page, moderate a comment or pull up site info.
* **Connect Claude, ChatGPT and more**: your site becomes an MCP server. Claude Desktop, Claude Code, Cursor and other MCP clients connect with a single API key, no extra configuration.
* **Manage content and media**: posts, pages, comments, media, menus and taxonomies, all callable by the AI through one registry.
* **Block editor and Site Editor**: read and edit the blocks of any post or page, use block patterns, and update block theme templates and template parts. Every change keeps a revision.
* **Revisions and custom fields**: list, compare and restore revisions, read and update public custom fields of posts and terms, and find and replace text inside a post.
* **Comments**: read, write, reply and moderate comments in bulk.
* **Elementor pages**: build pages with native Elementor widgets, and set the page template from chat.
* **Elementor 4 design**: create color and font tokens, global classes and site-wide tag styles, style any element per device and hover state, and add entrance and scroll animations. Styles are plain values checked against Elementor's own rules, never CSS code.
* **Checks its own work**: after every change the AI looks for empty headings, buttons or images, missing alt text, heading order, broken internal links and hand-typed colors, and fixes what it caused. Run the same check on any page, or audit the whole site in batches.
* **Undo a whole conversation**: every post and page the AI changes in a chat gets a restore point. Ask it to undo, and everything from that chat goes back, including Elementor designs. Posts it created move to the trash.
* **Safe edits for live pages**: bigger changes happen on a private draft copy with a preview link, and go live only when you say so.
* **Works with your cache plugin**: with WP Rocket, LiteSpeed Cache or W3 Total Cache, pages the AI changes are cleared from the cache right away, so visitors see the new version. Ask it to clear one page, a list of links or the whole site.
* **Contact Form 7 and WPForms**: the AI creates and edits forms, fields, email notifications and messages, and tells you where each form is placed. It reads Contact Form 7 entries saved by Flamingo, and WPForms entries when WPForms Pro stores them.
* **Knows your site**: the AI reads your builder, brand colors, fonts, design tokens, main menu and your own instructions before it builds, so new pages match the rest of the site.
* **Inspect plugins and themes**: search installed and WordPress.org plugins and themes, and read details, compatibility and abandoned-plugin info from chat.
* **Telegram bot**: chat with your site from Telegram through a bot.
* **Multiple AI providers**: OpenAI, Anthropic (Claude), Google Gemini, OpenRouter and any OpenAI-compatible endpoint. API keys are encrypted at rest with sodium and never shown again.


How to Connect a Telegram Bot to WordPress: Chat with Your Site’s AI (Smart MCP, Free)

https://youtu.be/pWnBJ_nltuM


= How approvals work =

When the AI wants to run a medium or high-risk tool, such as creating a post, moderating a comment or uploading media, the action pauses and appears as an approval request in the chat. Approve it in one click and the AI continues. You stay in control of everything the AI does.

= Security first =

Every available tool requires the appropriate WordPress capability, and actions that require approval must be explicitly approved before they run.

= Smart MCP Pro =

The free plugin is complete on its own. Smart MCP Pro is an optional add-on, sold separately on wpsmarto.com, for people who want the AI to help run and maintain the whole site. It adds these tools under the same permission and approval rules:

* Install, update, roll back and remove plugins and themes, and run core updates
* Malware scan and quarantine, plugin vulnerability checks and database backups
* Users and roles, site settings, theme editing and maintenance mode
* Beaver Builder pages: build and edit rows, columns and modules, page CSS, templates and global settings
* Settings, presets, preload and optimization of WP Rocket, LiteSpeed Cache, W3 Total Cache, Speed Optimizer by SiteGround, WP Fastest Cache, WP Super Cache and WP-Optimize
* File manager, PHP and WP-CLI tools for developers
* A Skills library, with built-in skills for page builders, Elementor addons, themes, WooCommerce, forms, custom fields and SEO plugins
* Administrator access for external MCP clients through an application password

[Compare Free and Pro](https://wpsmarto.com/smart-mcp/#compare)

== Installation ==

1. Upload the `smarto-smart-mcp` folder to `/wp-content/plugins/`, or install through the WordPress plugins screen.
2. Activate the plugin through the Plugins screen.
3. Go to **Smart MCP → Set up** and choose how you want to use it. For the Chat page, add your AI provider API key there.
4. Click **Test connection**, then save.
5. Open the **Smart MCP** chat and start asking.


== Frequently Asked Questions ==

= Which AI providers are supported? =

OpenAI, Anthropic (Claude), Google Gemini, OpenRouter and any OpenAI-compatible endpoint. Add your API key on the **AI Providers** page. Keys are encrypted at rest and never shown again.

= What MCP clients can connect? =

Any client that supports the Model Context Protocol, for example Claude Desktop, Claude Code or Cursor. Enable external access in Settings, generate an API key, then connect to `https://your-site.com/wp-json/smart-mcp/v1/mcp` (or use the discovery file `https://your-site.com/wp-json/smart-mcp/v1/.well-known/mcp.json`).

= What can external MCP clients do? =

External MCP clients are limited to content work: posts, pages, Elementor and block editor design, media, comments, taxonomies, store content and read-only site information. They cannot install, activate or update plugins and themes, manage users, change site settings or modify site code. External access is off by default and only works after you turn it on and generate a credential on the **Connections** page.

By default, requests from an external client run as a non-administrative user who can edit posts (for example an Editor). You can choose that account, or create a dedicated Editor account, under **Smart MCP > Connections > Permissions**, in "What can AI apps do on this site?".

= My site only has an administrator account. Can AI clients still edit pages? =

Yes. On **Smart MCP > Connections > Permissions**, tick the confirmation box under "Use my administrator account" and turn it on. AI clients then create and edit content under your name, but stay limited to the same content tools an Editor can use: plugins, themes, users, settings and site code remain out of reach. Every action is recorded in the Audit Log, and you can turn it off at any time.

= Is this safe? =

Every available tool requires the appropriate WordPress capability, and actions that require approval must be explicitly approved before they run.

= Can I chat from Telegram? =

Yes. Set up a Telegram bot on the **Telegram Bot** page, and you can chat with your site from Telegram.

= Does it work on multisite? =

Not yet. Multisite support is planned.

= Is there a Pro version? =

Yes. Smart MCP Pro is an optional add-on that installs next to this plugin and adds tools for managing and maintaining the whole site. Nothing in the free plugin is locked or limited, and the free plugin keeps working the same with or without Pro. See the [Free and Pro comparison](https://wpsmarto.com/smart-mcp/#compare).

== External services ==

Smart MCP connects to third-party services only when you configure them and only for the features you enable. Your API keys are stored encrypted and are sent only to the service you chose.

= AI providers =

The AI chat sends your messages, tool definitions and tool results to the AI provider you select on the **AI Providers** page. This is required for the chat to work. Supported providers and their privacy policies:

* **OpenAI**: [Privacy policy](https://openai.com/policies/privacy-policy), [Terms of use](https://openai.com/policies/terms-of-use)
* **Anthropic (Claude)**: [Privacy policy](https://www.anthropic.com/legal/privacy), [Terms of service](https://www.anthropic.com/legal/consumer-terms)
* **Google Gemini**: [Privacy policy](https://policies.google.com/privacy), [Terms of service](https://policies.google.com/terms)
* **OpenRouter**: [Privacy policy](https://openrouter.ai/privacy), [Terms of service](https://openrouter.ai/terms)

What is sent: your chat messages, the tool definitions available to the model, and the results of tool calls. This happens each time you send a message in the chat. No data is sent to an AI provider unless you have configured and selected that provider.

= Telegram =

If you enable the Telegram bot, the plugin sends and receives messages through the Telegram Bot API at `api.telegram.org`. This is required for the Telegram channel to work. It sends your bot token, chat ID and message content. See the [Telegram privacy policy](https://telegram.org/privacy) and [Terms of service](https://telegram.org/tos).

= WordPress.org plugin and theme directory =

When you search for or read details about plugins and themes from chat, the plugin queries the public WordPress.org API at `api.wordpress.org` for metadata such as name, version, ratings and compatibility. It sends only the plugin or theme slug. It does not download or install anything. See the [WordPress.org privacy policy](https://wordpress.org/about/privacy/) and [Terms of service](https://wordpress.org/about/terms/).

= Openverse image search =

When you ask the AI for an image without giving a URL, the image_search tool queries the Openverse API at `api.openverse.org`, a free library of openly licensed images run by WordPress.org. It sends only the search words the AI chose, for example "san diego beach". The image you pick is then downloaded from its original host (such as Flickr or Wikimedia Commons) into your media library. See the [Openverse terms of use](https://docs.openverse.org/terms_of_service.html) and the [WordPress.org privacy policy](https://wordpress.org/about/privacy/).

= Test from the internet (wpsmarto.com) =

Only when you click **Test from the internet** on the Connections page: your site sends its MCP server address (for example `https://example.com/wp-json/smart-mcp/v1/mcp`) to `wpsmarto.com/api/smart-mcp/reach-test`. Our server then sends that address the same requests an AI app sends, without any key, and returns who answered (your site, a security plugin, Cloudflare, your host's CDN or a firewall). Nothing else is sent and nothing is stored. See the [WP Smarto privacy policy](https://wpsmarto.com/privacy) and [terms](https://wpsmarto.com/terms).

= Pixabay image search (optional) =

Only if you save a Pixabay API key on the Settings page: the image_search tool sends your key and the search words to the Pixabay API at `pixabay.com/api/`, and a Pixabay page link you give the AI is looked up there by its image ID. The chosen image is then downloaded into your media library. Results are cached on your site for 24 hours. See the [Pixabay terms of service](https://pixabay.com/service/terms/), [API documentation](https://pixabay.com/api/docs/) and [privacy policy](https://pixabay.com/service/privacy/).

= MCP clients =

When you connect an external MCP client (Claude Desktop, Claude Code, Cursor, etc.), the client connects directly to your site's MCP endpoint. The plugin does not relay your data through any third-party server. The connection uses the credentials you generate in the plugin.



== Screenshots ==

1. Chat page: ask in plain language and the AI writes, edits and publishes content on your site. Conversations are saved, can be renamed and are listed on the left.
2. Connections page: turn on the MCP server, external access and OAuth, and create an API key for AI clients.
3. What can AI apps do on this site: choose a separate Editor account, or let AI clients work as your administrator account, limited to content.
4. Connected Apps list: setup steps for Claude, ChatGPT, Cursor, VS Code and other apps, with OAuth or an API key.
5. OAuth approval: see which app is asking, which account it will work as and what approving allows, then approve or deny.
6. AI Providers: pick the provider and model the Chat page and Telegram use, and see at a glance which providers are ready.
7. API keys: add, test, replace or remove a key for OpenAI, Anthropic, OpenRouter, Gemini or any OpenAI-compatible server. Keys are stored encrypted.
8. Telegram Bot setup: connect your bot with its BotFather token, and the webhook is connected for you.
9. Link your chat: send your bot a message and link that chat with one click, so only you can use the bot.
10. Audit Log: every chat message and tool call from the Chat page, AI clients and Telegram, with filters, results and CSV export.

