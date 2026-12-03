=== WooCommerce Conditional Content ===
Author: lucasstark

Create content blocks and show them on your store when the rules you set match.

Each content block has rules. Rules read the product, the cart, the customer, the page and the date. The store shows the content when the rules match.

Place a content block in four ways:
	A location on the product page, shop, cart, checkout, order received page or mini cart
	The Conditional Content block in the site editor and post editor
	The [woocommerce_conditional_content id="123"] shortcode, for page builders and widgets
	The woocommerce_conditional_content() template tag, for themes

Give a content block a Style and a Tone. The styles are Notice, Outline, Callout and Banner. The tones are Neutral, Info, Success, Warning and a custom colour. The message takes that look wherever it appears.

Show or hide any block with a condition set. A condition set is a saved group of rules. Choose one in the Display conditions panel of any block.

Blocks with cart rules follow the cart. They show and hide as the shopper changes the cart, on the same page view.

The rule types are:
General
	Always
Product
	Products
	Product Type
	Product Category
	Product Attributes
	Product Tag
	Product Price
	Product Custom Field
	Product Brand
Schedule
	Date
	Day
	Time
Stock
	Stock Status
	Stock Level
Sales
	Sale Date
	Sale Status
Membership
	User
	Role
	Authentication
Store
	Order Count and Status
	Ordered Product(s)
	Total Spent
	Days Since Last Order
Cart
	Cart Total Quantity
	Cart Total Monetary Amount
	Cart Products
	Cart Categories
	Cart Line Item Product
	Cart Line Item Quantity
Geography
	Country
	WPML Language Code
Taxonomy
	Product Category Archive
Page
	Page
	Post Type
	Singular or Archive

Developers add rule types, locations and facts through filters, and ask a condition set from code with wccc_matches().


See https://woocommerce.com/document/woocommerce-conditional-content/ for full documentation.

== Installation ==

1. Upload the entire 'woocommerce-conditional-content' folder to the '/wp-content/plugins/' directory
2. Activate the plugin through the 'Plugins' menu in WordPress
