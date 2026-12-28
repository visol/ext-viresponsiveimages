Responsive Images for TYPO3 CMS
===============================

This extensions provides a `ResponsiveImageViewHelper` and a `SrcSetViewHelper` to provide responsive images based on
the srcset approach. It supports crop variants, but also defining an own ratio.

While srcset is [supported in most current browsers](https://caniuse.com/srcset), for background images a similar approach
with a custom `data-bgset` attributes can be used.

## Compatibility and Maintenance

This package is currently maintained for the following versions:

| TYPO3 Version | Package Version | Branch | Maintained |
|---------------|-----------------|--------|------------|
| TYPO3 13.4.x  | 4.x             | master | Yes        |
| TYPO3 12.4.x  | 3.x             | -      | No         |
| TYPO3 11.5.x  | 2.x             | -      | No         |
| TYPO3 10.4.x  | 1.x             | -      | No         |
| TYPO3 9.5.x   | 0.9.x           | -      | No         |

### Usage in Fluid

#### Usage Example

This example ist showing the setup for a header image, added in the page properties in a desktop and mobile version. Sidenote: title="" to suppress the optional title attribute in the image tag.

Add ```{namespace viresp=Visol\Viresponsiveimages\ViewHelpers}```
to your Fluid template

```
<f:if condition="{page.files}">
    <f:if condition="{page.files.0.properties.crop}">
        <f:then>
            <div class="img-desktop hidden-xs">
            <viresp:responsiveImage
                    cropVariant="headerImageDesktop"
                    treatIdAsReference="true"
                    src="{page.files.0.uid}"
                    class="img-cropped"
                    alt="{page.files.0.properties.alternative}"
                    additionalAttributes="{data-sizes: 'auto'}"
                    title="{page.files.0.properties.title}"
            />
            </div>
            <div class="img-mobile hidden-sm hidden-md hidden-lg">
                <f:comment>
                    mobile image:
                    if set in editor 'teaserImageMobile' cropping is applied.
                    if not, the image is cropped in the given ratio from the center
                </f:comment>
                <viresp:responsiveImage
                        cropVariant="headerImageMobile"
                        treatIdAsReference="true"
                        ratio="4:2"
                        sizes="320,640"
                        src="{page.files.0.uid}"
                        class="img-autocropped"
                        alt="{page.files.0.properties.alternative}"
                        additionalAttributes="{data-sizes: 'auto'}"
                        title="{page.files.0.properties.title}"
                />
            </div>
        </f:then>
        <f:else>
            <div class="img-desktop hidden-xs">
                <f:comment>
                    no image cropping as ben seleted in the editor:
                    the image weill be cropped in the given ratio relative to the center
                    for desktop the full range of sizes will be generated
                </f:comment>
                <viresp:responsiveImage
                    treatIdAsReference="true"
                    ratio="1170:200"
                    src="{page.files.0.uid}"
                    class="img-autocropped"
                    alt="{page.files.0.properties.alternative}"
                    additionalAttributes="{data-sizes: 'auto'}"
                    title="{page.files.0.properties.title}"
            />
            </div>
            <div class="img-mobile hidden-sm hidden-md hidden-lg">
                <f:comment>
                    no image cropping as ben seleted in the editor:
                    the image weill be cropped in the given ratio relative to the center
                    for mobile only the given sizes (comma separated) will be generated
                </f:comment>
                <viresp:responsiveImage
                        treatIdAsReference="true"
                        ratio="4:2"
                        sizes="320,640"
                        src="{page.files.0.uid}"
                        class="img-autocropped"
                        alt="{page.files.0.properties.alternative}"
                        additionalAttributes="{data-sizes: 'auto'}"
                        title="{page.files.0.properties.title}"
                />
            </div>
        </f:else>
    </f:if>
</f:if>
```

#### Eager loading, e.g. for the LCP image

All images are lazy-loaded by lazysizes, so the browser only requests them after the JavaScript has run. For the image
that is visible right away (e.g. the first slide of a header slider), set `eager`. The image is then rendered with a real
`srcset`, a `src`, `width` and `height` from the largest candidate and `fetchpriority="high"`. As lazysizes does not
compute `sizes` for it, pass the rendered width with `eagerSizes` (default `100vw`).

```
<viresp:responsiveImage
    image="{image}"
    sizes="480,640,800,960"
    ratio="2.10"
    eager="{iterator.isFirst}"
    eagerSizes="(min-width: 960px) 960px, 100vw"
/>
```

If the template does not know whether its image comes first, e.g. in a partial used for every content element, use
`eagerIfFirst`. The image is eager unless an eager image was already rendered in this request, all later ones stay lazy:

```
<viresp:responsiveImage
    image="{image}"
    sizes="480,640,800,960"
    eagerIfFirst="1"
    eagerSizes="(min-width: 1024px) 400px, 100vw"
/>
```

#### AVIF with a fallback

To serve a modern format, set it in TypoScript. The ResponsiveImageViewHelper then renders a `<picture>` with a
`<source>` in that format and a single fallback `<img>` in the format of the original. As every size is processed in
the format, a short list of sizes is enough:

```
config.responsiveImage {
    sizes = 480, 720, 1080, 1600
    fileExtension = avif
    fallbackWidth = 960
}
```

```
<picture>
    <source type="image/avif" data-srcset="….avif 480w 320h, ….avif 720w 480h, ….avif 1080w 720h, ….avif 1600w 1067h">
    <img class="lazyload" data-sizes="auto" data-src="….jpg" src="data:image/gif;…" alt="…">
</picture>
```

`fileExtension` and `fallbackWidth` can also be passed to the ViewHelper, `fileExtension=""` renders a plain `<img>`.
SVG and GIF images always stay a plain `<img>`. If sizes are skipped as they are larger than `maxWidth`, the ratio,
the crop area or the original allow, the largest width it allows is added, so that `maxWidth="800"` still gets an
800px image.

The quality is set for all processed images by TYPO3: `$GLOBALS['TYPO3_CONF_VARS']['GFX']['avif_quality']` and
`['jpg_quality']`. ImageMagick needs an AVIF encoder (`convert -list format` must show `AVIF rw`, on Debian/Ubuntu the
package `libheif-plugin-aomenc`); without one, TYPO3 writes JPEG or PNG instead and the `<source>` is left out.
Encoding AVIF is slow: about a second for 1600px at ImageMagick's default speed, in the request that first renders
the image. Set a faster speed for the images of the `<source>` (the file is only slightly larger):

```
config.responsiveImage.additionalParameters = -sharpen 1x2 -define heic:speed=8
```

The `<picture>` element is inline: add `picture { display: contents; }` if layouts (flex, grid, `> img` selectors)
expect the `<img>` to be a direct child of its container.

For backgrounds with the lazysizes bgset plugin, use the BackgroundSetViewHelper, which adds the type and the fallback. Set
`data-sizes="auto"`: bgset only uses it by itself when there is a single set.

```
<div class="lazyload" data-sizes="auto" data-bgset="{viresp:backgroundSet(image: file, ratio: '3:2', maxWidth: 1920)}"></div>
```

The corresponding image editor setup in ```YourSitePackage/Configuration/TCA/Overrides/pages.php``` would look like this:

```
$GLOBALS['TCA']['pages']['types'][(string)\TYPO3\CMS\Frontend\Page\PageRepository::DOKTYPE_DEFAULT]['columnsOverrides']['media']['config']['overrideChildTca']['columns']['crop']['config']['cropVariants'] = [
    'headerImageDesktop' => [
        'title' => 'Header Image Desktop',
        'allowedAspectRatios' => [
            '1170:200' => [
                'title' => 'Letterbox Slot 1170:200',
                'value' => 1170 / 200,
            ]
        ],
        'coverAreas' => [
            [
                'x' => 0.02,
                'y' => 0.66,
                'width' => 0.96,
                'height' => 0.34,
            ]
        ]
    ],
    'headerImageMobile' => [
        'title' => 'Header Image Mobile',
        'allowedAspectRatios' => [
            '4:2' => [
                'title' => 'Square 4:2',
                'value' => 4 / 2,
            ]
        ],
        'coverAreas' => [
            [
                'x' => 0.02,
                'y' => 0.66,
                'width' => 0.96,
                'height' => 0.34,
            ]
        ]
    ]
];
``` 

### JavaScripts

If you want to support older browsers (e.g. IE) and/or use the bgset feature to create responsive background images,
you need to use the lazysizes library.

#### JavaScript bundled with this extension

The extension uses lazysizes.js along with the plugins respimg/ls.respimg.min.js, ls.parent-fit.min.js
and ls.bgset.min.js which are all included in `Resources/Private` and included by

```
page.includeJSFooterlibs {
	lazysizes1respimg = EXT:viresponsiveimages/Resources/Public/Javascripts/lazysizes/plugins/respimg/ls.respimg.min.js
	lazysizes2parentfit = EXT:viresponsiveimages/Resources/Public/Javascripts/lazysizes/plugins/parent-fit/ls.parent-fit.min.js
	lazysizes3bgset = EXT:viresponsiveimages/Resources/Public/Javascripts/lazysizes/plugins/bgset/ls.bgset.min.js
	lazysizes4core = EXT:viresponsiveimages/Resources/Public/Javascripts/lazysizes/lazysizes.min.js
}
```

#### Install using npm

The preferred way to include those libraries would be to disable the includes in your setup through the following
TypoScript configuration

```
page.includeJSFooterlibs {
	lazysizes1respimg >
	lazysizes2parentfit >
	lazysizes3bgset >
	lazysizes9core >
}
```

and install lazysizes through npm/yarn in your project

```
npm install --save lazysizes
```

or add lazysizes to the dependencies section of your package.json

```
"dependencies": {
   ...
   "lazysizes": "^5.1.1",
   ...
}
```

Then choose your favourite way to build/include the sources from there.
With **webpack** you would import the libraries in your main.js like:

```
import 'lazysizes/plugins/respimg/ls.respimg';
import 'lazysizes/plugins/parent-fit/ls.parent-fit';
import 'lazysizes/plugins/bgset/ls.bgset';
import 'lazysizes/lazysizes';
```

### Credits

https://www.npmjs.com/package/lazysizes

visol digitale Dienstleistungen GmbH, www.visol.ch
