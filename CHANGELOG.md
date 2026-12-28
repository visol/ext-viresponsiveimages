## Unreleased

[FEATURE] Add `eager` argument to the ResponsiveImageViewHelper: renders a real srcset, src, width and height with `fetchpriority="high"` instead of lazy-loading via lazysizes, e.g. for the LCP image. `eagerSizes` sets the sizes attribute (default `100vw`).
[FEATURE] Add `eagerIfFirst` argument to the ResponsiveImageViewHelper: the image is eager unless an eager image was already rendered in this request, e.g. for a partial used for every content element
[FEATURE] Render a `<picture>` with a `<source>` in a modern format such as AVIF and a single fallback `<img>` in the original format, when `config.responsiveImage.fileExtension` or the new `fileExtension` argument of the ResponsiveImageViewHelper is set. `fallbackWidth` (default 960) sets the width of the fallback. SVG and GIF stay a plain `<img>`, candidates the image processor could not write in the format are left out.
[FEATURE] `config.responsiveImage.additionalParameters` sets ImageMagick parameters for the images of the `<source>`, e.g. a faster AVIF encoder speed
[FEATURE] Add a BackgroundSetViewHelper that renders a `data-bgset` value with a set in that format, its `[type: …]` and the fallback image
[BUGFIX] Parse ratios with more than one digit in the SrcSetViewHelper (e.g. 21:10), like the ResponsiveImageViewHelper
[BUGFIX] Render an image smaller than all sizes in its own width instead of an empty srcset
[TASK] Render srcset candidates without a trailing space and without duplicate widths
[FEATURE] With a format, add the largest width the image allows (maxWidth, ratio, crop, original) as a final candidate when sizes had to be skipped, so that a short list of sizes still offers an image as large as before
[BUGFIX] Return an empty srcset from the SrcSetViewHelper instead of an undefined variable when the image cannot be processed

## 3.0.0 (2025-04-01)

[BREAKING] Don't set a title tag from the image properties by default. Pass the title as an additional viewhelper attribute if needed.

## 2.0.0 (2022-12-14)

[BUGFIX] Use absolute image URLs in SrcSet ViewHelper if requested
[TASK] Follow-up: Fix include of TCAdefaults.typoscript
[TASK] Fix include of TCAdefaults.typoscript
[BUGFIX] Use absolute image URLs in data-srcset if requested
[TASK] TYPO3 rector
[TASK] TYPO3 v11 compatibility
