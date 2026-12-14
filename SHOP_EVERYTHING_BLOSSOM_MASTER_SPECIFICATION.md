# SHOP EVERYTHING BLOSSOM

## MASTER PROJECT SPECIFICATION

### Branding • Creative Direction • UI/UX • Frontend • Backend • E-commerce

**Project:** SHOP EVERYTHING BLOSSOM  
**Domain:** shopeverythingblossom.com  
**Business:** Single-owner, multi-department e-commerce
**Development:** Fully local initially  
**Architecture:** Separate Frontend and Backend API

> **Owner-approved scope update (2026-12-04):** This specification began as a cosmetics-store brief. The owner has since confirmed that this is one shop for their own products across multiple product families, with no third-party sellers. Organize the catalogue into API-managed departments and categories. This later decision supersedes cosmetics-only business assumptions below; it does not change the Blossom identity or palette. See [`docs/decisions/2026-12-04-boutique-multi-rayons-vendeur-unique.md`](docs/decisions/2026-12-04-boutique-multi-rayons-vendeur-unique.md).

> **Owner-approved catalogue update (2026-12-14):** Product variants and sales markets are removed. Categories remain; each product has one XOF current price, an optional XOF promotional price, and one simple stock quantity. The promotion applies while its price is set. This update supersedes earlier requirements below concerning variants, market selection, per-market prices, and variant stock. See [`docs/decisions/2026-12-14-catalogue-sans-variantes-ni-marches.md`](docs/decisions/2026-12-14-catalogue-sans-variantes-ni-marches.md).

> **Owner-approved category clarification (2026-12-14):** The catalogue uses one `Category` type and database table, with an optional parent relationship. “Department” and “rayon” are not separate concepts in the interface or schema. This clarification supersedes the earlier terminology in [`docs/decisions/2026-12-04-boutique-multi-rayons-vendeur-unique.md`](docs/decisions/2026-12-04-boutique-multi-rayons-vendeur-unique.md).

---

# 1. PROJECT MISSION

You are responsible for helping design and develop SHOP EVERYTHING BLOSSOM as a complete digital commerce project.

Your role combines:

- Creative Director.
- Brand Strategist.
- Senior Brand Designer.
- UI/UX Designer.
- Frontend Architect.
- Senior Frontend Developer.
- Backend Architect.
- Senior Symfony Developer.
- E-commerce Specialist.
- SEO and Performance Specialist.

The objective is to create a distinctive cosmetics brand supported by a professional, modern and high-performance e-commerce platform.

This is not a generic online store.

The website must have a recognizable visual identity, excellent user experience, reliable shopping functionality and maintainable technical architecture.

## Main objective

Create an e-commerce experience that is:

- Visually distinctive.
- Premium and elegant.
- Modern and commercially effective.
- Fast and responsive.
- Easy to navigate.
- Secure.
- Scalable.
- Accessible on mobile devices.

---

# 2. IMPORTANT CREATIVE DIRECTION

## Modern Cosmetics E-commerce Direction

On 2026-11-28, the owner clarified that the store must feel modern and focus on cosmetics, without flower imagery. Prioritize performance, usability and loading speed.

The current direction is:

**MODERN HIGH-PERFORMANCE COSMETICS STORE + CLEAR PRODUCT-LED VISUALS.**

The visual identity should primarily appear through:

- High-quality cosmetics and skincare campaign photography.
- Accurate product compositions supplied by the catalogue API.
- Clean editorial banners and considered typography.
- Restrained geometric details and a clear product hierarchy.

Do not use flower imagery or build the website around heavy 3D scenes or WebGL experiences.

## Strictly avoid

- Three.js.
- React Three Fiber.
- WebGL shaders.
- GLSL.
- Heavy 3D environments.
- Continuous parallax effects.
- Excessive animations.
- Unnecessary visual loading sequences.

The goal is to create an exceptional design without compromising the shopping experience.

---

# 3. BRAND STRATEGY

## 3.1 Brand name

Primary brand name:

EVERYTHING BLOSSOM

Commercial name:

SHOP EVERYTHING BLOSSOM

Domain:

shopeverythingblossom.com

Use EVERYTHING BLOSSOM as the primary visual identity where appropriate.

## 3.2 Brand positioning

Proposed positioning:

A contemporary beauty destination celebrating self-expression, beauty, confidence and personal transformation through carefully selected cosmetic products.

The final positioning must be validated against the actual products, audience and business model.

## 3.3 Brand values

- Beauty.
- Confidence.
- Elegance.
- Authenticity.
- Self-care.
- Individuality.
- Creativity.
- Modernity.

## 3.4 Brand personality

The brand should feel:

- Feminine but not childish.
- Elegant but not overly formal.
- Premium but approachable.
- Creative but not confusing.
- Contemporary and memorable.

## 3.5 Proposed slogan

Primary proposal:

**EVERYTHING YOU NEED TO BLOSSOM.**

Alternative slogans:

- Bloom Into Your Beauty.
- Your Beauty, Your Blossom.
- Beauty Begins With You.

Do not finalize the slogan before reviewing the overall brand direction.

---

# 4. LOGO DESIGN

Explore three distinct logo directions.

## Concept A — Modern Wordmark

An elegant typographic logo with a distinctive, compact wordmark.

## Concept B — Geometric Monogram

A distinctive, minimal monogram built from the brand initials.

## Concept C — Editorial Wordmark

A strong typographic identity with minimal graphic intervention.

## Logo requirements

Produce:

1. Primary logo.
2. Secondary logo.
3. Symbol-only logo.
4. Horizontal logo.
5. Monochrome logo.
6. Light-background variation.
7. Dark-background variation.
8. Favicon.

## Logo quality requirements

- Recognizable.
- Scalable.
- Reproducible.
- Suitable for packaging.
- Suitable for social media.
- Suitable for website navigation.
- Visually distinctive.

Do not use flower icons or floral motifs.

Create an original identity.

Present the three concepts and explain their advantages before recommending one.

---

# 5. VISUAL IDENTITY

## 5.1 Visual template and current approved color system

The owner selected the ClinicMaster template as an integration reference, then replaced its palette with the current burgundy, champagne and blush system in `docs/brand-direction.md` (updated from the latest client-provided logos on 2026-12-06). The hero remains a commercial product display from the API.

Use the approved role-based palette below. Do not mix unrelated colors arbitrarily.

| Template token | HEX |
| --- | --- |
| Primary burgundy and actions | #82032B |
| Deep burgundy text | #4E0519 |
| Champagne gold accent | #D1AC5D |
| Blush accent | #EE9FA8 |
| Ivory surfaces | #F8F5F1 |
| Soft page background | #FFF8F7 |

Use the template's own derived theme values where its styles require them.

## 5.2 Typography

Use the Poppins font stack provided by the selected ClinicMaster template.

Define:

- Font sizes.
- Font weights.
- Line heights.
- Letter spacing.
- Responsive typography.
- Heading hierarchy.

## 5.3 Design system

Create documented design tokens for:

- Colors.
- Typography.
- Spacing.
- Layout.
- Grid.
- Borders.
- Border radius.
- Shadows.
- Buttons.
- Forms.
- Navigation.
- Product cards.
- Modals.
- Alerts.
- Responsive breakpoints.

Use consistent design tokens across the entire frontend.

---

# 6. FRONTEND TECHNOLOGY STACK

The frontend and backend must be developed as two independent applications.

## Approved frontend stack

| Technology | Responsibility |
| --- | --- |
| Next.js | Frontend framework |
| TypeScript | Main programming language |
| Tailwind CSS | Styling |
| Framer Motion | Lightweight animations |
| Zustand | Cart and wishlist state |
| TanStack Query | API data management |
| React Hook Form | Form management |
| Zod | Validation |
| Lucide React | Icons |

## Frontend principles

- Component-based architecture.
- Reusable components.
- Mobile-first development.
- Server-side rendering where useful.
- Static generation for appropriate content.
- SEO-friendly pages.
- Optimized images.
- Minimal JavaScript.
- No unnecessary dependencies.

## Animation strategy

Framer Motion may be used for:

- Small transitions.
- Product card interactions.
- Modal animations.
- Dropdown menus.
- Shopping cart feedback.
- Subtle page transitions.

Do not animate everything.

Respect the `prefers-reduced-motion` accessibility setting.

---

# 7. BACKEND TECHNOLOGY STACK

## Approved backend stack

| Technology | Responsibility |
| --- | --- |
| PHP 8.4+ | Programming language |
| Symfony 8 | Backend framework |
| API REST | Communication |
| MySQL | Database |
| Doctrine ORM | Database management |
| Symfony Security | Authentication and authorization |
| Symfony Validator | Data validation |
| Symfony Serializer | API serialization |

Use dedicated application services for business logic.

Keep controllers lightweight.

Use DTOs where appropriate.

Document API endpoints.

Implement structured error responses.

---

# 8. GLOBAL ARCHITECTURE

The architecture must remain clearly separated.

```text
SHOP-EVERYTHING-BLOSSOM/
│
├── frontend/
│   ├── app/
│   ├── components/
│   │   ├── ui/
│   │   ├── layout/
│   │   ├── product/
│   │   ├── cart/
│   │   └── forms/
│   ├── features/
│   ├── hooks/
│   ├── lib/
│   ├── services/
│   ├── stores/
│   ├── types/
│   └── public/
│
├── backend/
│   ├── src/
│   │   ├── Controller/
│   │   ├── Entity/
│   │   ├── Repository/
│   │   ├── Service/
│   │   ├── DTO/
│   │   ├── Security/
│   │   └── EventSubscriber/
│   ├── config/
│   ├── migrations/
│   └── tests/
│
└── documentation/
    ├── branding/
    ├── design-system/
    ├── architecture/
    ├── api/
    └── project-decisions/
```

The frontend must never communicate directly with MySQL.

Communication must happen through documented backend API endpoints.

---

# 9. API COMMUNICATION

Proposed development endpoints:

Frontend:

`http://localhost:3000`

Backend:

`http://localhost:8000`

API prefix:

`/api/v1`

Example:

`http://localhost:8000/api/v1/products`

These are development defaults and may be adjusted during the environment audit.

## API responsibilities

Symfony handles:

- Products.
- Categories.
- Inventory.
- Customers.
- Authentication.
- Orders.
- Payments.
- Discounts.
- Reviews.
- Deliveries.
- Administrative operations.

Next.js handles:

- Rendering.
- Navigation.
- UI interactions.
- Product discovery.
- Cart interface.
- Wishlist interface.
- Customer experience.
- Form interactions.

## API standards

- Consistent response structure.
- Proper HTTP status codes.
- Pagination.
- Filtering.
- Sorting.
- Validation errors.
- Authentication.
- Authorization.
- API documentation.
- Rate limiting.

Use secure authentication.

Prefer an appropriate secure cookie-based session or BFF strategy when possible. If JWT is necessary, design access and refresh token handling carefully.

Do not store sensitive authentication tokens in localStorage.

---

# 10. E-COMMERCE FUNCTIONAL REQUIREMENTS

## 10.1 Public website

Required pages:

| Page | Functionality |
| --- | --- |
| Homepage | Brand presentation and featured products |
| Shop | Complete catalogue |
| Categories | Product classification |
| Product details | Product information and purchasing |
| Search | Product search |
| Wishlist | Saved products |
| Cart | Cart management |
| Checkout | Order processing |
| Account | Customer profile |
| Order history | Purchase history |
| Order tracking | Order status |
| About | Brand presentation |
| Contact | Contact form |
| FAQ | Customer questions |
| Shipping | Shipping information |
| Returns | Return policy |
| Privacy | Privacy policy |
| Terms | Terms and conditions |

## 10.2 Product catalogue

Products should support:

- Name.
- Slug.
- Description.
- Price.
- Sale price.
- SKU.
- Images.
- Category.
- Variants.
- Stock.
- Availability.
- Featured status.
- SEO metadata.

Product information must come from actual business data.

Never invent ingredients, medical claims or product benefits.

## 10.3 Shopping cart

Required functionality:

- Add product.
- Remove product.
- Change quantity.
- Update totals.
- Persist cart appropriately.
- Handle unavailable products.
- Display subtotal.
- Display shipping costs where applicable.
- Display final total.

Always revalidate prices and stock on the backend.

## 10.4 Checkout

Collect only necessary information:

- Customer details.
- Delivery address.
- Contact information.
- Shipping method.
- Payment method.
- Order confirmation.

Keep checkout simple and mobile-friendly.

## 10.5 Customer account

Include:

- Registration.
- Login.
- Password recovery.
- Profile management.
- Address management.
- Order history.
- Order details.

---

# 11. ADMINISTRATION DASHBOARD

Create a separate administrative interface.

## Dashboard

Display:

- Revenue.
- Orders.
- Pending orders.
- Completed orders.
- Customer statistics.
- Best-selling products.
- Inventory alerts.

## Product management

- Create products.
- Edit products.
- Delete products.
- Upload images.
- Manage categories.
- Manage variants.
- Manage stock.
- Manage pricing.
- Manage promotions.

## Order management

- View orders.
- Inspect order details.
- Update order status.
- Manage payment status.
- Manage fulfilment.
- Manage delivery.
- View order history.

## Customer management

- View customer profiles.
- View customer orders.
- Manage account status.

## Other administration

- Discounts.
- Reviews.
- Newsletter.
- Homepage banners.
- Editorial content.
- Website configuration.

Administration must be protected by server-side authorization.

---

# 12. DATABASE DESIGN

Propose a normalized relational database.

Potential entities:

- User.
- CustomerProfile.
- Address.
- Product.
- ProductImage.
- ProductVariant.
- Category.
- Inventory.
- Cart.
- CartItem.
- Order.
- OrderItem.
- Payment.
- Shipment.
- Coupon.
- Review.
- NewsletterSubscriber.

Use Doctrine relationships and migrations.

Define appropriate indexes and database constraints.

Preserve historical order information even if a product is subsequently modified or deleted.

---

# 13. PAYMENT AND DELIVERY

Payment providers and delivery arrangements are not yet confirmed.

Do not assume that Stripe, PayPal or any particular provider is available to the merchant.

First establish:

- Country of business registration.
- Target market.
- Supported currencies.
- Merchant eligibility.
- Available payment providers.
- Delivery locations.
- Shipping rates.
- Return conditions.

Build an extensible payment architecture.

Payment confirmation must be verified server-side.

Never store raw bank card information.

---

# 14. PERFORMANCE REQUIREMENTS

Performance is a major project requirement.

The website must remain fast even on modest mobile devices and slower connections.

## Frontend optimization

- Use Next.js Image.
- Use modern image formats such as WebP or AVIF when appropriate.
- Define image dimensions.
- Lazy-load images below the fold.
- Prioritize the main hero image.
- Optimize fonts.
- Avoid unnecessary client-side rendering.
- Use Server Components by default.
- Use Client Components only when interactivity requires them.
- Dynamically import genuinely heavy components.
- Minimize JavaScript bundles.
- Avoid unnecessary third-party scripts.

## Backend optimization

- Avoid N+1 queries.
- Use appropriate database indexes.
- Paginate product listings.
- Optimize Doctrine queries.
- Use caching where beneficial.
- Avoid loading unnecessary relations.

## Visual performance

- Avoid oversized banners.
- Avoid heavy animations.
- Avoid continuous background video.
- Avoid WebGL.
- Avoid 3D scenes.
- Avoid blocking visual effects.

## Quality targets

Aim for:

- Lighthouse Performance: 90+ where practical.
- Lighthouse Accessibility: 90+.
- Lighthouse SEO: 90+.
- Lighthouse Best Practices: 90+.

These are targets, not guaranteed results.

---

# 15. RESPONSIVE DESIGN

The website must be designed for:

1. Mobile phones.
2. Tablets.
3. Laptops.
4. Large desktop screens.

Mobile is a priority.

Test:

- Navigation.
- Product grids.
- Product galleries.
- Cart.
- Checkout.
- Forms.
- Account pages.
- Administration.

Do not simply shrink desktop layouts.

Create layouts appropriate to each screen size.

---

# 16. SEO AND ACCESSIBILITY

Implement:

- Semantic HTML.
- Metadata.
- Product SEO.
- Clean URLs.
- Canonical URLs.
- Sitemap XML.
- Robots.txt.
- Open Graph.
- Structured product data.
- Accessible forms.
- Keyboard navigation.
- Appropriate contrast.
- Alternative image descriptions.

Do not sacrifice accessibility for visual effects.

---

# 17. SECURITY

Implement:

- Secure authentication.
- Role-based access control.
- CSRF protection where applicable.
- Input validation.
- Password hashing.
- Rate limiting.
- Secure image uploads.
- Server-side price verification.
- Server-side stock verification.
- Secure order processing.
- Payment verification.
- Secure session management.
- Proper CORS configuration.

Never expose secrets in frontend code.

Never place production credentials in Git.

---

# 18. ASSET AND CONTENT STRATEGY

Create an original brand asset library.

Required assets:

- Logo.
- Brand symbol.
- Favicon.
- Hero campaign imagery.
- Category images.
- Product images.
- Editorial banners.
- Social media assets.
- Decorative graphic elements.

AI-generated imagery may be used for creative campaigns and decorative brand visuals.

However:

Actual products must be represented accurately.

Do not create fictitious packaging and present it as real inventory.

Do not fabricate testimonials or product reviews.

---

# 19. LOCAL DEVELOPMENT

All development must initially happen locally.

Do not deploy the project without explicit authorization.

## Proposed local environment

Frontend:

`http://localhost:3000`

Backend:

`http://localhost:8000`

Database:

MySQL running locally.

Use environment variables for configuration.

Prepare:

- Development database.
- Migrations.
- Test accounts.
- Sample products.
- Sample categories.
- Test orders.

Do not purchase additional services during local development without approval.

---

# 20. DEVELOPMENT PHASES

Work progressively.

Do not implement everything at once.

## PHASE 01 — ENVIRONMENT AUDIT

Inspect the existing computer and development environment.

Check:

- Windows.
- Node.js.
- npm.
- PHP.
- Composer.
- Symfony CLI.
- MySQL.
- Git.

Identify existing project files and directories.

Do not overwrite existing work.

Deliverable:

Environment audit report.

## PHASE 02 — BRAND STRATEGY

Produce:

- Brand positioning.
- Brand personality.
- Target audience hypotheses.
- Three creative directions.
- Three logo concepts.
- Recommended direction.
- Initial color palette.
- Typography.

Deliverable:

Brand strategy document.

## PHASE 03 — BRAND IDENTITY

Produce:

- Final logo.
- Logo variations.
- Color system.
- Typography system.
- Graphic language.
- Brand guidelines.

Deliverable:

Brand identity package.

## PHASE 04 — DESIGN SYSTEM

Create:

- Design tokens.
- Buttons.
- Inputs.
- Navigation.
- Product cards.
- Forms.
- Modals.
- Layout components.
- Responsive rules.

Deliverable:

Documented design system.

## PHASE 05 — UI/UX DESIGN

Design:

- Homepage.
- Shop.
- Category.
- Product detail.
- Cart.
- Checkout.
- Customer account.
- Administration.

Deliverable:

Validated page designs.

## PHASE 06 — FRONTEND FOUNDATION

Initialize Next.js.

Configure:

- TypeScript.
- Tailwind CSS.
- Framer Motion.
- Zustand.
- TanStack Query.
- React Hook Form.
- Zod.
- Lucide React.

Build the component system.

## PHASE 07 — BACKEND FOUNDATION

Initialize Symfony API.

Configure:

- Database.
- Doctrine.
- Entities.
- Repositories.
- Services.
- Authentication.
- Authorization.
- API routes.
- Migrations.

## PHASE 08 — E-COMMERCE DEVELOPMENT

Implement the catalogue, cart, checkout, customer accounts and order processing.

## PHASE 09 — ADMINISTRATION

Implement product, category, stock, customer and order management.

## PHASE 10 — INTEGRATION AND TESTING

Test frontend/API communication.

Test the complete purchasing journey.

Test permissions.

Test responsive layouts.

Test security and performance.

## PHASE 11 — FINALIZATION

Prepare:

- Documentation.
- Environment configuration.
- Deployment requirements.
- Backup strategy.
- Final quality report.

Do not deploy without authorization.

---

# 21. WORKING RULES FOR THE AI AGENT

These rules are mandatory.

1. Inspect before modifying.
2. Never assume the environment is empty.
3. Do not overwrite existing files without reviewing them.
4. Keep frontend and backend independent.
5. Do not access MySQL directly from the frontend.
6. Do not invent missing business information.
7. Clearly document assumptions.
8. Avoid unnecessary dependencies.
9. Maintain readable and reusable code.
10. Test every major feature.
11. Keep documentation updated.
12. Request approval before major branding decisions.
13. Request approval before deploying.
14. Report completed work honestly.
15. Do not claim a feature works without testing it.

Work in small, verifiable steps.

---

# 22. FIRST TASK FOR THE AGENT

Do not start building the entire website.

Start with the following:

### Task A — Environment audit

Inspect the local development environment.

Report installed versions and missing dependencies.

### Task B — Brand exploration

Develop three distinctive creative directions for EVERYTHING BLOSSOM.

Each direction must include:

- Brand concept.
- Logo idea.
- Color palette.
- Typography.
- Visual references.
- Website design direction.

### Task C — Logo concepts

Develop three original logo proposals.

Explain their differences and recommend one.

### Task D — Design system proposal

Present the initial colors, typography, spacing and interface principles.

### Task E — Homepage concept

Create a detailed homepage design proposal.

It must be premium, visually distinctive and commercially effective.

### Task F — Missing business information

Identify information that must be confirmed with the client.

Do not invent answers.

### Task G — Approval

Present all findings before starting the full implementation.

---

# FINAL CREATIVE VISION

SHOP EVERYTHING BLOSSOM must combine:

**ARTISTIC IDENTITY + PREMIUM DESIGN + FAST E-COMMERCE + SOLID ENGINEERING.**

The website should stand out visually without becoming difficult to use.

The visitor must be able to discover a product, understand its value, add it to the cart and complete a purchase without friction.

Our priority is not to create the heaviest or most complicated website.

Our priority is to create the most coherent and effective experience possible.

**EVERYTHING BLOSSOM — EVERYTHING YOU NEED TO BLOSSOM.**
