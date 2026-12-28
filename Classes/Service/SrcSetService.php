<?php
namespace Visol\Viresponsiveimages\Service;

/*
 * This file is inspired by the Visol.Neos.ResponsiveImages package.
 *
 * (c) visol digitale Dienstleistungen GmbH, www.visol.ch
 *
 * This package is Open Source Software. For the full copyright and license
 * information, please view the LICENSE file which was distributed with this
 * source code.
 */

use TYPO3\CMS\Core\Imaging\ImageManipulation\Area;
use TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantCollection;
use TYPO3\CMS\Core\Resource\AbstractFile;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileType;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManager;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Extbase\Service\ImageService;

/**
 * Render the srcset attribute with responsive images. Accepts mostly the same parameters as the uri.image ViewHelper of the Neos.Media package:
 * asset, maximumWidth, maximumHeight, allowCropping, ratio.
 */
class SrcSetService
{

    /**
     * @var ImageService
     */
    protected $imageService;

    /**
     * @param ImageService $imageService
     */
    public function injectImageService(ImageService $imageService)
    {
        $this->imageService = $imageService;
    }

    /**
     * Returns a processed image path
     *
     * @param FileInterface $image
     * @param float $ratio
     * @param int $maximumWidth
     * @param int $maximumHeight
     * @param string $crop
     * @param string $cropVariant
     * @param array $sizes
     * @param boolean $absolute
     * @return string
     * @throws \Exception
     */
    public function getSrcSetAttribute($image, $ratio, $maximumWidth, $maximumHeight, $crop, $cropVariant, array $sizes, $absolute = false)
    {
        return $this->renderSrcSetAttribute(
            $this->getSrcSetCandidates($image, $ratio, $maximumWidth, $maximumHeight, $crop, $cropVariant, $sizes, $absolute)
        );
    }

    /**
     * @param array<array{uri: string, width: int, height: int}> $candidates
     */
    public function renderSrcSetAttribute(array $candidates): string
    {
        $srcSetData = [];
        foreach ($candidates as $candidate) {
            $srcSetData[] = $candidate['uri'] . ' ' . $candidate['width'] . 'w ' . $candidate['height'] . 'h';
        }

        return implode(', ', $srcSetData);
    }

    /**
     * Ratio as float, from a float value (e.g. 1.5) or a ratio string (e.g. 16:9)
     */
    public function parseRatio(mixed $ratio): ?float
    {
        if (is_numeric($ratio)) {
            return (float)$ratio;
        }
        if (preg_match('/(\d+):(\d+)/', (string)$ratio, $matches) && (int)$matches[2] > 0) {
            return $matches[1] / $matches[2];
        }

        return null;
    }

    /**
     * The images of a <picture>: the srcset of its <source> in a format such as AVIF, and the images of its <img>, a
     * single fallback of fallbackWidth in the format of the original. Without a format (argument, else
     * config.responsiveImage.fileExtension), for SVG and GIF, or if the image processor cannot write the format, there
     * is no source and the <img> gets the srcset in the format of the original.
     *
     * @param FileInterface $image
     * @param float|null $ratio
     * @param int|null $maximumWidth
     * @param int|null $maximumHeight
     * @param string|bool|null $crop
     * @param string|null $cropVariant
     * @return array{type: string|null, sources: list<array{uri: string, width: int, height: int}>, images: list<array{uri: string, width: int, height: int}>}
     */
    public function getPictureCandidates($image, $ratio, $maximumWidth, $maximumHeight, $crop, $cropVariant, ?string $sizes, bool $absolute, ?string $fileExtension, ?int $fallbackWidth): array
    {
        $configuration = $this->getConfiguration();
        $sizes = GeneralUtility::intExplode(',', $sizes ?: $configuration['sizes'], true);
        $fileExtension = strtolower(trim($fileExtension ?? $configuration['fileExtension']));
        $arguments = [$image, $ratio, $maximumWidth, $maximumHeight, $crop, $cropVariant];

        if ($fileExtension !== '' && !in_array(strtolower($image->getExtension()), ['svg', 'gif'], true)) {
            // With a short list of sizes, the largest width the image allows (e.g. maxWidth 800 between 720 and 1080)
            // would be missing, so it is added. The fallback is never larger than the image allows either.
            $sources = $this->getSrcSetCandidates(...$arguments, sizes: $sizes, absolute: $absolute, fileExtension: $fileExtension, addLargestWidth: true, additionalParameters: $configuration['additionalParameters']);
            if ($sources !== []) {
                return [
                    'type' => 'image/' . ($fileExtension === 'jpg' ? 'jpeg' : $fileExtension),
                    'sources' => $sources,
                    'images' => $this->getSrcSetCandidates(...$arguments, sizes: [$fallbackWidth ?: $configuration['fallbackWidth']], absolute: $absolute, addLargestWidth: true),
                ];
            }
        }

        // an image smaller than all sizes still gets its own width instead of no image at all
        $images = $this->getSrcSetCandidates(...$arguments, sizes: $sizes, absolute: $absolute)
            ?: $this->getSrcSetCandidates(...$arguments, sizes: $sizes, absolute: $absolute, addLargestWidth: true);

        return ['type' => null, 'sources' => [], 'images' => $images];
    }

    /**
     * @return array{sizes: string, fileExtension: string, fallbackWidth: int, additionalParameters: string}
     */
    public function getConfiguration(): array
    {
        try {
            $typoScript = GeneralUtility::makeInstance(ConfigurationManager::class)
                ->getConfiguration(ConfigurationManagerInterface::CONFIGURATION_TYPE_FULL_TYPOSCRIPT);
        } catch (\RuntimeException) {
            // no TypoScript in this context, arguments still work
            $typoScript = [];
        }
        $configuration = $typoScript['config.']['responsiveImage.'] ?? [];

        return [
            'sizes' => (string)($configuration['sizes'] ?? ''),
            'fileExtension' => (string)($configuration['fileExtension'] ?? ''),
            'fallbackWidth' => (int)($configuration['fallbackWidth'] ?? 0) ?: 960,
            'additionalParameters' => trim((string)($configuration['additionalParameters'] ?? '')),
        ];
    }

    /**
     * Returns the processed images of the srcset, in the order of the given sizes
     *
     * @param FileInterface $image
     * @param float $ratio
     * @param int $maximumWidth
     * @param int $maximumHeight
     * @param string $crop
     * @param string $cropVariant
     * @param array $sizes
     * @param boolean $absolute
     * @param string|null $fileExtension Target format of the processed images, e.g. avif. Null keeps the format of the
     *        original. If the image processor cannot write it (TYPO3 then writes jpg or png), no candidates are returned.
     * @param boolean $addLargestWidth When sizes had to be skipped as they are larger than the image allows, add a final
     *        candidate with the largest width it allows
     * @param string $additionalParameters ImageMagick parameters for the processed images, e.g. a faster encoder speed.
     *        They replace TYPO3's default sharpening.
     * @return list<array{uri: string, width: int, height: int}>
     * @throws \Exception
     */
    public function getSrcSetCandidates($image, $ratio, $maximumWidth, $maximumHeight, $crop, $cropVariant, array $sizes, $absolute = false, ?string $fileExtension = null, bool $addLargestWidth = false, string $additionalParameters = ''): array
    {
        if (!is_array($sizes) || !count($sizes) > 0) {
            throw new \Exception('No sizes defined.', 1519837126);
        }

        if (!$image instanceof FileInterface) {
            throw new \Exception('No asset given for rendering.', 1519844659);
        }

        if ($image->getProperty('type') == FileType::IMAGE->value) {
            $assetWidth = $image->getProperty('width');
            $assetHeight = $image->getProperty('height');
        }

        $cropString = $crop;
        if ($cropString === null && $image->hasProperty('crop') && $image->getProperty('crop')) {
            $cropString = $image->getProperty('crop');
        }
        $cropVariantCollection = CropVariantCollection::create((string)$cropString);
        $cropVariant = $cropVariant ?: 'default';
        $cropArea = $cropVariantCollection->getCropArea($cropVariant);
        $absoluteCropArea = $cropArea->isEmpty() ? null : $cropArea->makeAbsoluteBasedOnFile($image);

        $candidates = [];
        $sizeSkipped = false;
        foreach ($sizes as $size) {
            if (!$this->fitsInto($size, $ratio, $assetWidth, $assetHeight, $maximumWidth, $maximumHeight)) {
                $sizeSkipped = true;
                continue;
            }
            $candidate = $this->processCandidate($image, $size, $ratio, $absoluteCropArea, $absolute, $fileExtension, $additionalParameters);
            if ($candidate === false) {
                // the processor cannot write the format, the other sizes would not be any different
                return [];
            }
            if ($candidate !== null) {
                $candidates[$candidate['width']] = $candidate;
            }
        }

        if ($addLargestWidth && $sizeSkipped) {
            $largestWidth = $this->getLargestWidth($ratio, $assetWidth, $assetHeight, $maximumWidth, $maximumHeight, $absoluteCropArea);
            if ($largestWidth > 0 && !isset($candidates[$largestWidth])) {
                $candidate = $this->processCandidate($image, $largestWidth, $ratio, $absoluteCropArea, $absolute, $fileExtension, $additionalParameters);
                if (is_array($candidate)) {
                    $candidates[$candidate['width']] ??= $candidate;
                }
            }
        }

        return array_values($candidates);
    }

    private function fitsInto(int $size, $ratio, $assetWidth, $assetHeight, $maximumWidth, $maximumHeight): bool
    {
        if ($size > $assetWidth || (isset($maximumWidth) && $size > $maximumWidth)) {
            return false;
        }
        if (!$ratio) {
            return true;
        }
        $height = floor($size / $ratio);

        return $height <= $assetHeight && (!isset($maximumHeight) || $height <= $maximumHeight);
    }

    /**
     * The largest width the image can be rendered at without upscaling, within maxWidth, maxHeight and the crop area
     */
    private function getLargestWidth($ratio, $assetWidth, $assetHeight, $maximumWidth, $maximumHeight, ?Area $absoluteCropArea): int
    {
        $width = (float)$assetWidth;
        $height = (float)$assetHeight;
        if ($absoluteCropArea !== null) {
            $width = $absoluteCropArea->getWidth();
            $height = $absoluteCropArea->getHeight();
        }
        if (isset($maximumWidth)) {
            $width = min($width, $maximumWidth);
        }
        if ($ratio) {
            $width = min($width, $height * $ratio);
            if (isset($maximumHeight)) {
                $width = min($width, $maximumHeight * $ratio);
            }
        }

        return (int)floor($width);
    }

    /**
     * @return array{uri: string, width: int, height: int}|null|false null if there is no URI, false if the processor
     *         wrote another format than requested
     */
    private function processCandidate(FileInterface $image, int $size, $ratio, ?Area $absoluteCropArea, bool $absolute, ?string $fileExtension, string $additionalParameters = ''): array|null|false
    {
        $currentWidth = null;
        $currentHeight = null;
        $currentMaximumHeight = null;
        if ($ratio) {
            $currentWidth = $size;
            $currentMaximumHeight = floor($size / $ratio);
            $currentHeight = $currentMaximumHeight;
        }

        $processingInstructions = [
            'width' => $currentWidth . 'c',
            'height' => $currentHeight . 'c',
            'maxWidth' => $size,
            'maxHeight' => $currentMaximumHeight,
            'crop' => $absoluteCropArea,
        ];
        if ($fileExtension) {
            $processingInstructions['fileExtension'] = $fileExtension;
        }
        if ($additionalParameters !== '') {
            $processingInstructions['additionalParameters'] = $additionalParameters;
        }

        $processedImage = $this->imageService->applyProcessingInstructions($image, $processingInstructions);
        if ($fileExtension && strtolower($processedImage->getExtension()) !== $fileExtension) {
            return false;
        }
        $imageUri = $this->imageService->getImageUri($processedImage, $absolute);
        if ($imageUri === null) {
            return null;
        }

        return [
            'uri' => $imageUri,
            'width' => (int)$processedImage->getProperty('width'),
            'height' => (int)$processedImage->getProperty('height'),
        ];
    }
}
