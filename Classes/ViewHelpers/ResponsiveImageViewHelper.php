<?php

namespace Visol\Viresponsiveimages\ViewHelpers;

/*                                                                        *
 * This script is part of the TYPO3 project - inspiring people to share!  *
 *                                                                        *
 * TYPO3 is free software; you can redistribute it and/or modify it under *
 * the terms of the GNU General Public License version 2 as published by  *
 * the Free Software Foundation.                                          *
 *                                                                        *
 * This script is distributed in the hope that it will be useful, but     *
 * WITHOUT ANY WARRANTY; without even the implied warranty of MERCHAN-    *
 * TABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General      *
 * Public License for more details.                                       *
 *                                                                        */

use TYPO3\CMS\Extbase\Service\ImageService;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractTagBasedViewHelper;
use TYPO3Fluid\Fluid\Core\ViewHelper\Exception;
use TYPO3\CMS\Core\Resource\Exception\ResourceDoesNotExistException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\TagBuilder;
use Visol\Viresponsiveimages\Service\SrcSetService;

class ResponsiveImageViewHelper extends AbstractTagBasedViewHelper
{

    /**
     * allow multidigit ratio values like 1024:768 or 4:3
     */
    const RATIO_PATTERN = '/(\d+):(\d+)/';

    private const PLACEHOLDER = 'data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==';

    /**
     * @var string
     */
    protected $tagName = 'img';

    /**
     * @var SrcSetService
     */
    protected $srcSetService;

    protected ImageService $imageService;

    /**
     * A page is rendered in one request, PHP resets this between requests
     */
    protected static bool $eagerImageRendered = false;

    /**
     * @param SrcSetService $srcSetService
     */
    public function injectSrcSetService(SrcSetService $srcSetService)
    {
        $this->srcSetService = $srcSetService;
    }

    public function __construct()
    {
        parent::__construct();
        $this->imageService = GeneralUtility::makeInstance(ImageService::class);
    }

    /**
     * Initialize arguments.
     */
    public function initializeArguments()
    {
        $this->registerArgument('additionalAttributes', 'array', 'Additional tag attributes. They will be added directly to the resulting HTML tag.', false);
        $this->registerArgument('data', 'array', 'Additional data-* attributes. They will each be added with a "data-" prefix.', false);

        $this->registerArgument('class', 'string', 'CSS class(es) for this element');
        $this->registerArgument('dir', 'string', 'Text direction for this HTML element. Allowed strings: "ltr" (left to right), "rtl" (right to left)');
        $this->registerArgument('id', 'string', 'Unique (in this file) identifier for this HTML element.');
        $this->registerArgument('lang', 'string', 'Language for this element. Use short names specified in RFC 1766');
        $this->registerArgument('style', 'string', 'Individual CSS styles for this element');
        $this->registerArgument('title', 'string', 'Tooltip text of element');
        $this->registerArgument('alt', 'string', 'Specifies an alternate text for an image');

        $this->registerArgument(
            'src',
            'string',
            'a path to a file, a combined FAL identifier or an uid (int).
            If $treatIdAsReference is set, the integer is considered the uid of the sys_file_reference record.
            If you already got a FAL object, consider using the $image parameter instead',
            false,
            ''
        );
        $this->registerArgument('treatIdAsReference', 'bool', 'given src argument is a sys_file_reference record', false, false);
        $this->registerArgument('image', 'object', 'a FAL object');

        $this->registerArgument('crop', 'string|bool', 'overrule cropping of image (setting to FALSE disables the cropping set in FileReference)');
        $this->registerArgument('cropVariant', 'string', 'select a cropping variant, in case multiple croppings have been specified or stored in FileReference', false, 'default');

        $this->registerArgument('sizes', 'string', 'Comma-separated list of image sizes');
        $this->registerArgument('ratio', 'string', 'Ratio of the image. This can be a float value (e.g. 1.5) or a ratio string (e.g. 1:2)');
        $this->registerArgument('maxWidth', 'int', 'maximum width of the image');
        $this->registerArgument('maxHeight', 'int', 'maximum height of the image');
        $this->registerArgument('absolute', 'bool', 'Force absolute URL', false, false);
        $this->registerArgument('eager', 'bool', 'Load the image right away with high priority instead of lazily via lazysizes, e.g. for the LCP image', false, false);
        $this->registerArgument('eagerIfFirst', 'bool', 'Load the image right away like eager, unless an eager image was already rendered in this request', false, false);
        $this->registerArgument('eagerSizes', 'string', 'Value of the sizes attribute of an eager image, as there is no lazysizes to compute it', false, '100vw');
        $this->registerArgument('fileExtension', 'string', 'Render a <picture> with a <source> in this format, e.g. avif, and a single fallback <img> in the format of the original. Defaults to config.responsiveImage.fileExtension, an empty value renders a plain <img>');
        $this->registerArgument('fallbackWidth', 'int', 'Width of the single fallback image of a <picture>. Defaults to config.responsiveImage.fallbackWidth');
    }

    /**
     * Resizes a given image (if required) and renders the respective img tag
     *
     * @see https://docs.typo3.org/typo3cms/TyposcriptReference/ContentObjects/Image/
     *
     * @throws Exception
     * @return string Rendered tag
     */
    public function render()
    {
        if (($this->arguments['src'] === '' && is_null($this->arguments['image'])) || ($this->arguments['src'] !== '' && !is_null($this->arguments['image']))) {
            throw new Exception('You must either specify a string src or a File object.', 1382284106);
        }

        $sourceTag = null;
        try {
            $image = $this->imageService->getImage($this->arguments['src'], $this->arguments['image'], $this->arguments['treatIdAsReference']);
            $picture = $this->srcSetService->getPictureCandidates(
                $image,
                $this->srcSetService->parseRatio($this->arguments['ratio']),
                $this->arguments['maxWidth'],
                $this->arguments['maxHeight'],
                $this->arguments['crop'],
                $this->arguments['cropVariant'],
                $this->arguments['sizes'],
                (bool)$this->arguments['absolute'],
                $this->arguments['fileExtension'],
                $this->arguments['fallbackWidth']
            );
            $images = $picture['images'];
            if ($picture['type'] !== null) {
                $sourceTag = new TagBuilder('source');
                $sourceTag->addAttribute('type', $picture['type']);
            }
            // the srcset goes to the <source> of a <picture>, else to the <img>
            $srcSetTag = $sourceTag ?? $this->tag;
            $srcSetString = $this->srcSetService->renderSrcSetAttribute($sourceTag ? $picture['sources'] : $images);

            $eager = $this->arguments['eager'] || ($this->arguments['eagerIfFirst'] && !self::$eagerImageRendered);
            if ($eager && $images !== []) {
                self::$eagerImageRendered = true;

                // width and height only give the aspect ratio, the largest candidate has the most precise one
                $largestCandidate = $this->getLargestCandidate($sourceTag ? $picture['sources'] : $images);
                if (isset($this->arguments['class'])) {
                    $this->tag->addAttribute('class', $this->arguments['class']);
                }
                $srcSetTag->addAttributes(['srcset' => $srcSetString, 'sizes' => $this->arguments['eagerSizes']]);
                $this->tag->addAttributes(
                    [
                        'src' => $this->getLargestCandidate($images)['uri'],
                        'width' => $largestCandidate['width'],
                        'height' => $largestCandidate['height'],
                        'fetchpriority' => 'high',
                    ]
                );
            } else {
                $classNames = ['lazyload'];
                if (isset($this->arguments['class'])) {
                    $classNames[] = $this->arguments['class'];
                }
                $this->tag->addAttributes(['class' => implode(' ', $classNames), 'data-sizes' => 'auto']);
                // lazysizes copies data-srcset to srcset, data-src to src, and sets the sizes of the <source> too
                $srcSetTag->addAttribute('data-srcset', $srcSetString);
                if ($sourceTag) {
                    // a placeholder srcset on the <img> would win over the src in browsers without the format
                    $this->tag->addAttributes(['data-src' => $images[0]['uri'] ?? '', 'src' => self::PLACEHOLDER]);
                } else {
                    $this->tag->addAttribute('srcset', self::PLACEHOLDER);
                }
            }

            $title = $image->getProperty('title');

            // The alt-attribute is mandatory to have valid html-code, therefore add it even if it is empty
            $this->tag->addAttribute('alt', $this->arguments['alt'] ?: $image->getProperty('alternative') ?: '');
            // render title attribute only if title is set as viewhelper argument
            if (isset($this->arguments['title']) && !empty(trim($this->arguments['title']))) {
                $this->tag->addAttribute('title', $this->arguments['title']);
            }
            else {
                // remove title attribute set by registerUniversalTagAttributes() to avoid empty " " title attribute
                $this->tag->removeAttribute('title');
            }
        } catch (ResourceDoesNotExistException $e) {
            // thrown if file does not exist
        } catch (\UnexpectedValueException $e) {
            // thrown if a file has been replaced with a folder
        } catch (\RuntimeException $e) {
            // RuntimeException thrown if a file is outside of a storage
        } catch (\InvalidArgumentException $e) {
            // thrown if file storage does not exist
        }

        if ($sourceTag !== null) {
            return (new TagBuilder('picture', $sourceTag->render() . $this->tag->render()))->render();
        }

        return $this->tag->render();
    }

    /**
     * @param array<array{uri: string, width: int, height: int}> $candidates
     * @return array{uri: string, width: int, height: int}|null
     */
    private function getLargestCandidate(array $candidates): ?array
    {
        $largestCandidate = null;
        foreach ($candidates as $candidate) {
            if ($largestCandidate === null || $candidate['width'] > $largestCandidate['width']) {
                $largestCandidate = $candidate;
            }
        }

        return $largestCandidate;
    }
}
