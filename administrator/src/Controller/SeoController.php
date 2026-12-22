<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\JsonRefusalTrait;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryAncestry;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper as FrontendAlfaHelper;
use Exception;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Router\Route;
use Joomla\Input\Input;

/**
 * SEO Preview Controller - Full UTF-8 Support
 *
 * @since  1.0.0
 */
class SeoController extends BaseController
{
    use JsonRefusalTrait;

    /**
     * Keep getResultObject() off the task map. It stays public only because the
     * seo.multilingual layout calls it on an instance; it is not a request endpoint.
     *
     * @param array $config An optional associative array of configuration settings.
     * @param MVCFactoryInterface|null $factory The factory.
     * @param CMSApplicationInterface|null $app The Application for the dispatcher.
     * @param Input|null $input The Input object for the request.
     *
     * @since  2.0.0
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null, ?CMSApplicationInterface $app = null, ?Input $input = null)
    {
        parent::__construct($config, $factory, $app, $input);

        $this->unregisterTask('getResultObject');
    }

    /**
     * Update SEO preview HTML via AJAX
     *
     * @return void
     *
     * @since  1.0.0
     */
    public function getPreview()
    {
        // Check for request forgeries, then the right to the form the preview belongs to.
        $this->requireToken();
        $this->requirePermission($this->mayPreview(itemType: RequestScalar::cmd($this->input, 'itemType')));

        // Ensure UTF-8 encoding for JSON response
        header('Content-Type: application/json; charset=utf-8');

        $app = Factory::getApplication();

        try {
            $input = $app->getInput();

            // Get form data with proper UTF-8 handling
            $title = RequestScalar::string($input, 'title');
            $metaTitle = RequestScalar::string($input, 'metaTitle');
            $metaDesc = RequestScalar::string($input, 'metaDesc');
            $alias = RequestScalar::string($input, 'alias');
            $content = RequestScalar::string($input, 'content');

            $additionalContent = $input->get('additionalContent', [], 'array');
            // Sanitize each field
            array_walk($additionalContent, function (&$value) {
                $value = strip_tags($value ?? '');
            });

            $focusKeyword = RequestScalar::string($input, 'focusKeyword');
            $robots = RequestScalar::string($input, 'robots');
            $itemId = RequestScalar::int($input, 'itemId');
            $itemType = RequestScalar::string($input, 'itemType', 'category');
            // The language of the tab the preview belongs to, whose row the alias is made for.
            $language = RequestScalar::cmd($input, 'language');
            // The categories the form puts the record in, which its address is built in: a product's main category
            // and its other categories (numbers joined by commas), a category's parent.
            $category = RequestScalar::int($input, 'category');
            $categories = array_values(array_filter(
                array_map('intval', explode(',', RequestScalar::string($input, 'categories'))),
                static fn (int $id): bool => $id > 0,
            ));

            $displayData = $this->getResultObject(
                itemId: $itemId,
                title: $title,
                metaTitle: $metaTitle,
                metaDesc: $metaDesc,
                alias: $alias,
                content: $content,
                additionalContent: $additionalContent,
                focusKeyword: $focusKeyword,
                itemType: $itemType,
                robots: $robots,
                language: $language,
                category: $category,
                categories: $categories,
                // maybe add fieldJsSelectors maybe, but we set them on initial preview
            );

            // Render layout
            $html = LayoutHelper::render('seo.preview', $displayData, null, ['component' => 'com_alfa', 'client' => 1]);

            // Return JSON response with alias included
            echo new JsonResponse([
                'html' => $html,
            ], Text::_('COM_ALFA_SEO_PREVIEW_SUCCESS'), false);
        } catch (Exception $e) {
            echo new JsonResponse(null, ErrorText::of($e), true);
        }

        $app->close();
    }

    /**
     * May the current user preview SEO for this form: create or edit on the section the posted
     * itemType names (item, category or manufacturer).
     *
     * A missing or unknown itemType falls back to any of those three sections, the forms that
     * carry the preview. The preview is analysis only and stores nothing.
     *
     * @param string $itemType The posted itemType, or '' when absent.
     *
     *
     * @since  2.0.0
     */
    private function mayPreview(string $itemType): bool
    {
        $sections = ['items', 'categories', 'manufacturers'];
        $named = AlfaHelper::permissionSection($itemType);

        if (\in_array($named, $sections, true)) {
            $sections = [$named];
        }

        $user = Factory::getApplication()->getIdentity();

        foreach ($sections as $section) {
            if (
                AlfaHelper::can(section: $section, action: 'edit', user: $user)
                || AlfaHelper::can(section: $section, action: 'create', user: $user)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get initial SEO preview data for PHP rendering. The language is the row's the preview is of (its tab's,
     * lower-snake); an alias left empty is shown as the save makes it there, and none given reads as the default
     * content language, as a record without a language of its own is read. The address is the page's in that
     * language once the record is saved as the form has it ({@see self::address()}).
     *
     * @param int $category The category the form puts the record in: a product's main category, a category's parent.
     * @param int[] $categories A product's other categories in the form.
     *
     * @return object Display data for layout
     *
     * @since  1.0.0
     */
    public function getResultObject($itemId = 0, $title = '', $metaTitle = '', $metaDesc = '', $alias = '', $content = '', $additionalContent = null, $focusKeyword = '', $itemType = 'category', $robots = '', $fieldJsSelectors = null, string $language = '', int $category = 0, array $categories = [])
    {
        $app = WebApp::of(Factory::getApplication());
        $config = $app->getConfig();
        $siteName = $config->get('sitename');
        $siteNameOnPageTitle = $app->get('sitename_pagetitles', 0);

        // Get values from item
        $title ??= '';
        $metaTitle = $metaTitle ?: $title;
        $metaDesc ??= '';
        $alias ??= '';
        $content ??= '';
        $additionalContent ??= [];
        $focusKeyword ??= '';
        $itemId ??= 0;

        if (!empty($siteNameOnPageTitle)) {
            if ($siteNameOnPageTitle == 1) { // Before
                $metaTitle = $siteName . ' - ' . $metaTitle;
            } else { // After
                $metaTitle = $metaTitle . ' - ' . $siteName;
            }
        }

        $language = $language !== '' ? $language : MultilingualHelper::getDefaultLanguageTag();

        // Generate alias if empty
        if (empty($alias) && !empty($title)) {
            $alias = $this->generateAlias(text: (string) $title, language: $language);
        }

        // The page's address with the alias the save makes of the one typed, as the save cleans it.
        $address = $this->address(
            itemId: (int) $itemId,
            itemType: (string) $itemType,
            alias: $alias !== '' ? $this->generateAlias(text: (string) $alias, language: $language) : '',
            language: $language,
            category: $category,
            categories: $categories,
        );

        $combinedContent = $this->combineContent($content, $additionalContent);

        // Run SEO analysis
        $analysis = $this->analyzeSEO($title, $metaTitle, $metaDesc, $alias, $content, $combinedContent, $focusKeyword, $robots, language: $language);

        // Calculate overall score
        $score = $this->calculateScore($analysis);

        $displayData = (object) [
            'url' => $address,
            'title' => $title,
            'metaTitle' => $metaTitle,
            'metaDesc' => $metaDesc,
            'alias' => $alias,
            'content' => $content,
            'additionalContent' => $additionalContent,
            'focusKeyword' => $focusKeyword,
            'robots' => $robots,
            'siteName' => $siteName,
            'analysis' => $analysis,
            'score' => $score,
            'itemId' => $itemId,
            'itemType' => $itemType,
            'fieldJsSelectors' => $fieldJsSelectors,
        ];

        return $displayData;
    }

    /**
     * Combine multiple content fields for SEO analysis
     *
     * @param string $mainContent Main content field
     * @param array $additionalContent Additional content fields (key => value)
     *
     * @return string Combined content
     *
     * @since  1.0.0
     */
    protected function combineContent($mainContent, $additionalContent = [])
    {
        // Start with main content
        $combined = trim($mainContent);

        // Add additional content fields
        if (is_array($additionalContent) && !empty($additionalContent)) {
            foreach ($additionalContent as $fieldName => $fieldContent) {
                $fieldContent = trim($fieldContent);

                if (!empty($fieldContent)) {
                    // Add separator if combined content is not empty
                    if (!empty($combined)) {
                        $combined .= '. ';
                    }

                    $combined .= $fieldContent;
                }
            }
        }

        return $combined;
    }

    /**
     * The address the record's page has in one language once the record is saved as the form has it, as the site
     * names it: the site's router builds it from the record's link, as the shop's own links to the page are built, in
     * that language (&lang, as Joomla's language filter links each language's page; a site without the filter has one
     * address for the page), with the alias the save gives the record in the record's own part of the link (id:alias,
     * as Joomla's links name a record with its alias). Where a menu item opens the record itself, the address is the
     * menu item's, which no alias changes, as on the site.
     *
     * A product's link goes through the category the shop's links to it go through, of the categories the form gives
     * it ({@see CategoryAncestry::linkCategory()}). A saved category is read where it is saved, under its saved parent.
     * A category not saved yet has no row the router could read it from: its page will be the one below its parent's,
     * where the router puts a product of that category, so its address is built as that product's is. A record not
     * saved yet with no alias, nor a name to make one of, shows the page it is to be under.
     *
     * @param int $itemId The record, 0 while it is not saved yet.
     * @param string $itemType 'category' for a category, else a product.
     * @param string $alias The alias the save gives the record in this language, '' while there is none.
     * @param string $language The tab's language, any form.
     * @param int $category The category the form puts the record in: a product's main category, a category's parent.
     * @param int[] $categories A product's other categories in the form.
     *
     * @return string The absolute address.
     *
     * @since  3.0.1
     */
    private function address(int $itemId, string $itemType, string $alias, string $language, int $category, array $categories): string
    {
        $code = Multilanguage::isEnabled() ? $this->languageCode(language: $language) : '';
        $named = static fn (int $id): string => $alias !== '' ? $id . ':' . rawurlencode($alias) : (string) $id;
        $category = max(0, $category);

        if ($itemType === 'category' && $itemId > 0) {
            $link = 'index.php?option=com_alfa&view=items&category_id=' . $named($itemId);
        } else {
            if ($itemType !== 'category') {
                $category = CategoryAncestry::linkCategory(default: $category, categoryIds: $categories);
            }

            $link = $itemId > 0 || $alias !== ''
                ? 'index.php?option=com_alfa&view=item&id=' . $named($itemId) . '&category_id=' . $category
                : 'index.php?option=com_alfa&view=items&category_id=' . $category;
        }

        return Route::link(client: 'site', url: $link . ($code !== '' ? '&lang=' . $code : ''), xhtml: false, absolute: true);
    }

    /**
     * The published content language a tab's language is, in Joomla's form ("el-GR"), as the site's links name a
     * language; '' when none is.
     *
     * @param string $language The tab's language, any form ("el_gr", "el-GR").
     *
     * @since  3.0.1
     */
    private function languageCode(string $language): string
    {
        $tag = MultilingualHelper::normaliseTag(tag: $language);

        foreach (array_keys(LanguageHelper::getLanguages('lang_code')) as $code) {
            if (MultilingualHelper::normaliseTag(tag: (string) $code) === $tag) {
                return (string) $code;
            }
        }

        return '';
    }

    /**
     * Analyze SEO factors with full UTF-8 support
     *
     * @param string $title Page title
     * @param string $metaTitle Meta title
     * @param string $metaDesc Meta description
     * @param string $alias URL alias
     * @param string $content Content
     * @param string $focusKeyword Focus keyword
     * @param string $language The row's language, whose rules the keyword's forms are made by
     *
     * @return array Analysis results
     *
     * @since  1.0.0
     */
    protected function analyzeSEO($title, $metaTitle, $metaDesc, $alias, $content, $combinedContent, $focusKeyword = '', $robots = '', string $language = '')
    {
        $checks = [];

        $contentToAnalyze = trim(trim($content) . (!empty(trim($combinedContent)) ? '. ' . trim($combinedContent) : ''));

        // Match frontend behavior: use title if metaTitle is empty
        $effectiveTitle = trim($metaTitle) !== '' ? $metaTitle : $title;

        // Use mb_strlen for proper UTF-8 character counting
        $titleLength = mb_strlen($effectiveTitle, 'UTF-8');

        // Add note if using fallback title
        if (trim($metaTitle) === '' && !empty($title)) {
            $checks[] = [
                'status' => 'info',
                'message' => Text::_('COM_ALFA_SEO_CHECK_USING_TITLE_AS_META'),
                'score' => 90,
            ];
        }

        // Title length check
        if (empty($effectiveTitle)) {
            $checks[] = [
                'status' => 'error',
                'message' => Text::_('COM_ALFA_SEO_CHECK_TITLE_MISSING'),
                'score' => 0,
            ];
        } elseif ($titleLength < 30) {
            $checks[] = [
                'status' => 'warning',
                'message' => Text::sprintf('COM_ALFA_SEO_CHECK_TITLE_SHORT', $titleLength),
                'score' => 30,
            ];
        } elseif ($titleLength > 60) {
            $checks[] = [
                'status' => 'warning',
                'message' => Text::sprintf('COM_ALFA_SEO_CHECK_TITLE_LONG', $titleLength),
                'score' => 70,
            ];
        } else {
            $checks[] = [
                'status' => 'good',
                'message' => Text::sprintf('COM_ALFA_SEO_CHECK_TITLE_GOOD', $titleLength),
                'score' => 100,
            ];
        }

        $effectiveDescription = trim($metaDesc) !== '' ? $metaDesc : $content;

        // Meta description check
        if (trim($metaDesc) === '' && !empty($content)) {
            $checks[] = [
                'status' => 'info',
                'message' => Text::_('COM_ALFA_SEO_CHECK_USING_CONTENT_AS_META'),
                'score' => 90,
            ];
        }

        $metaDesc = FrontendAlfaHelper::cleanContent(
            html: $effectiveDescription,
            removeTags: true,
            removeScripts: true,
            removeIsolatedPunctuation: false,
        );

        $descLength = mb_strlen($effectiveDescription, 'UTF-8');
        if (empty($effectiveDescription)) {
            $checks[] = [
                'status' => 'error',
                'message' => Text::_('COM_ALFA_SEO_CHECK_DESC_MISSING'),
                'score' => 0,
            ];
        } elseif ($descLength < 120) {
            $checks[] = [
                'status' => 'warning',
                'message' => Text::sprintf('COM_ALFA_SEO_CHECK_DESC_SHORT', $descLength),
                'score' => 40,
            ];
        } elseif ($descLength > 160) {
            $checks[] = [
                'status' => 'info',
                'message' => Text::sprintf('COM_ALFA_SEO_CHECK_DESC_LONG', $descLength),
                'score' => 80,
            ];
        } else {
            $checks[] = [
                'status' => 'good',
                'message' => Text::sprintf('COM_ALFA_SEO_CHECK_DESC_GOOD', $descLength),
                'score' => 100,
            ];
        }

        // URL/Alias check
        if (empty($alias)) {
            $checks[] = [
                'status' => 'info',
                'message' => Text::_('COM_ALFA_SEO_CHECK_ALIAS_AUTO'),
                'score' => 60,
            ];
        } elseif (mb_strlen($alias, 'UTF-8') > 100) {
            // Increased limit to 100 chars for better flexibility
            $checks[] = [
                'status' => 'warning',
                'message' => Text::_('COM_ALFA_SEO_CHECK_ALIAS_LONG'),
                'score' => 60,
            ];
        } elseif (!preg_match(self::aliasPattern(), $alias)) {
            // Check for valid URL characters (Joomla already normalized it)
            $checks[] = [
                'status' => 'warning',
                'message' => Text::_('COM_ALFA_SEO_CHECK_ALIAS_SPECIAL'),
                'score' => 50,
            ];
        } else {
            $checks[] = [
                'status' => 'good',
                'message' => Text::_('COM_ALFA_SEO_CHECK_ALIAS_GOOD'),
                'score' => 100,
            ];
        }

        // Content length check
        if (empty($contentToAnalyze)) {
            $checks[] = [
                'status' => 'warning',
                'message' => Text::_('COM_ALFA_SEO_CHECK_CONTENT_MISSING'),
                'score' => 60,
            ];
        } else {
            $wordCount = $this->word_count($contentToAnalyze);
            $wordLimit = 100;

            if ($wordCount < $wordLimit) {
                $checks[] = [
                    'status' => 'warning',
                    'message' => Text::sprintf('COM_ALFA_SEO_CHECK_CONTENT_SHORT', $wordCount, $wordLimit),
                    'score' => 40,
                ];
            } else {
                $checks[] = [
                    'status' => 'good',
                    'message' => Text::sprintf('COM_ALFA_SEO_CHECK_CONTENT_GOOD', $wordCount),
                    'score' => 100,
                ];
            }

            // Readability check
            $readability = $this->calculateReadability($contentToAnalyze);
            if ($readability !== null) {
                $checks[] = $readability;
            }
        }

        // Focus keyword analysis (if provided)
        if (!empty($focusKeyword)) {
            $keywordChecks = $this->analyzeFocusKeyword($focusKeyword, $effectiveTitle, $metaDesc, $alias, $contentToAnalyze, language: $language);
            $checks = array_merge($checks, $keywordChecks);
        }

        // Robots meta tag check
        if (!empty($robots)) {
            if ($robots === 'noindex, follow') {
                $checks[] = [
                    'status' => 'warning',
                    'message' => Text::_('COM_ALFA_SEO_ROBOTS_NOINDEX_FOLLOW_DESC'),
                    'score' => 30,
                ];
            } elseif ($robots === 'noindex, nofollow') {
                $checks[] = [
                    'status' => 'error',
                    'message' => Text::_('COM_ALFA_SEO_ROBOTS_NOINDEX_NOFOLLOW_DESC'),
                    'score' => 0,
                ];
            } elseif ($robots === 'index, follow') {
                $checks[] = [
                    'status' => 'good',
                    'message' => Text::_('COM_ALFA_SEO_ROBOTS_INDEX_FOLLOW_DESC'),
                    'score' => 100,
                ];
            } elseif ($robots === 'index, nofollow') {
                $checks[] = [
                    'status' => 'warning',
                    'message' => Text::_('COM_ALFA_SEO_ROBOTS_INDEX_NOFOLLOW_DESC'),
                    'score' => 60,
                ];
            } else {
                // For any custom/unknown robots value
                $checks[] = [
                    'status' => 'warning',
                    'message' => Text::sprintf('COM_ALFA_SEO_CHECK_ROBOTS_CUSTOM', $robots),
                    'score' => 50,
                ];
            }
        } else {
            $checks[] = [
                'status' => 'info',
                'message' => Text::_('COM_ALFA_SEO_ROBOTS_GLOBAL_DESC'),
                'score' => 100,
            ];
        }

        return $checks;
    }

    /**
     * Analyze focus keyword usage with full UTF-8 support
     *
     * @param string $keyword Focus keyword
     * @param string $title Effective title
     * @param string $metaDesc Meta description
     * @param string $alias URL alias
     * @param string $content Content
     * @param string $language The row's language, whose rules the forms compared are made by
     *
     * @return array Keyword analysis results
     *
     * @since  1.0.0
     */
    protected function analyzeFocusKeyword($keyword, $title, $metaDesc, $alias, $content, string $language = '')
    {
        $checks = [];
        $keyword = mb_strtolower(trim($keyword), 'UTF-8');

        if (empty($keyword)) {
            return $checks;
        }

        $keywordAlias = $this->generateAlias(text: $keyword, language: $language);
        $titleAlias = $this->generateAlias(text: (string) $title, language: $language);
        $metaDescAlias = $this->generateAlias(text: (string) $metaDesc, language: $language);

        // Keyword in title
        if (mb_stripos($titleAlias, $keywordAlias, 0, 'UTF-8') !== false) {
            // Check if it's at the beginning
            if (str_starts_with($titleAlias, $keywordAlias)) {
                $checks[] = [
                    'status' => 'good',
                    'message' => Text::_('COM_ALFA_SEO_CHECK_KEYWORD_IN_TITLE_START'),
                    'score' => 100,
                ];
            } else {
                $checks[] = [
                    'status' => 'good',
                    'message' => Text::_('COM_ALFA_SEO_CHECK_KEYWORD_IN_TITLE'),
                    'score' => 90,
                ];
            }
        } else {
            $checks[] = [
                'status' => 'warning',
                'message' => Text::_('COM_ALFA_SEO_CHECK_KEYWORD_NOT_IN_TITLE'),
                'score' => 40,
            ];
        }

        // Keyword in description
        if (mb_stripos($metaDescAlias, $keywordAlias, 0, 'UTF-8') !== false) {
            $checks[] = [
                'status' => 'good',
                'message' => Text::_('COM_ALFA_SEO_CHECK_KEYWORD_IN_DESC'),
                'score' => 100,
            ];
        } else {
            $checks[] = [
                'status' => 'warning',
                'message' => Text::_('COM_ALFA_SEO_CHECK_KEYWORD_NOT_IN_DESC'),
                'score' => 50,
            ];
        }

        // Keyword in URL (using normalized alias)
        if (mb_stripos($alias, $keywordAlias, 0, 'UTF-8') !== false) {
            $checks[] = [
                'status' => 'good',
                'message' => Text::_('COM_ALFA_SEO_CHECK_KEYWORD_IN_URL'),
                'score' => 100,
            ];
        } else {
            $checks[] = [
                'status' => 'info',
                'message' => Text::_('COM_ALFA_SEO_CHECK_KEYWORD_NOT_IN_URL'),
                'score' => 70,
            ];
        }

        // Keyword density in content
        if (!empty($content)) {
            // clean the content first
            $contentText = FrontendAlfaHelper::cleanContent(
                html: $content,
                removeTags: true,
                removeScripts: true,
                removeIsolatedPunctuation: false,
            );

            // count the words
            $wordCount = $this->word_count($contentText);

            // count keyword density in content
            $contentTextAlias = $this->generateAlias(text: (string) $content, language: $language);
            $keywordCount = substr_count($contentTextAlias, $keywordAlias);

            if ($wordCount > 0) {
                $density = ($keywordCount / $wordCount) * 100;

                if ($keywordCount === 0) {
                    $checks[] = [
                        'status' => 'error',
                        'message' => Text::_('COM_ALFA_SEO_CHECK_KEYWORD_NOT_IN_CONTENT'),
                        'score' => 0,
                    ];
                } elseif ($density >= 0.5 && $density <= 2.5) {
                    $checks[] = [
                        'status' => 'good',
                        'message' => Text::sprintf('COM_ALFA_SEO_CHECK_KEYWORD_DENSITY_GOOD', round($density, 2)),
                        'score' => 100,
                    ];
                } elseif ($density > 2.5) {
                    $checks[] = [
                        'status' => 'warning',
                        'message' => Text::sprintf('COM_ALFA_SEO_CHECK_KEYWORD_DENSITY_HIGH', round($density, 2)),
                        'score' => 60,
                    ];
                } else {
                    $checks[] = [
                        'status' => 'info',
                        'message' => Text::sprintf('COM_ALFA_SEO_CHECK_KEYWORD_DENSITY_LOW', round($density, 2)),
                        'score' => 70,
                    ];
                }
            }
        }

        return $checks;
    }

    /**
     * Calculate readability score
     *
     * @param string $text Content text
     *
     * @return array|null Readability check result
     *
     * @since  1.0.0
     */
    protected function calculateReadability($text)
    {
        if (empty($text)) {
            return null;
        }

        // Split into sentences
        $text = FrontendAlfaHelper::cleanContent(
            html: $text,
            removeTags: true,
            removeScripts: true,
            removeIsolatedPunctuation: false,
        );

        $sentences = preg_split('/[.!?]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        $words = $this->word_count($text);
        $sentenceCount = count($sentences);

        if ($sentenceCount === 0 || $words === 0) {
            return null;
        }

        $avgWordsPerSentence = $words / $sentenceCount;

        // Simple readability assessment
        if ($avgWordsPerSentence <= 15) {
            return [
                'status' => 'good',
                'message' => Text::sprintf('COM_ALFA_SEO_READABILITY_EASY', round($avgWordsPerSentence, 1)),
                'score' => 100,
            ];
        } elseif ($avgWordsPerSentence <= 20) {
            return [
                'status' => 'info',
                'message' => Text::sprintf('COM_ALFA_SEO_READABILITY_MODERATE', round($avgWordsPerSentence, 1)),
                'score' => 85,
            ];
        } else {
            return [
                'status' => 'warning',
                'message' => Text::sprintf('COM_ALFA_SEO_READABILITY_DIFFICULT', round($avgWordsPerSentence, 1)),
                'score' => 60,
            ];
        }
    }

    /**
     * Calculate overall SEO score
     *
     * @param array $checks Analysis checks
     *
     * @return int Score (0-100)
     *
     * @since  1.0.0
     */
    protected function calculateScore(array $checks): int
    {
        if (empty($checks)) {
            return 0;
        }

        $totalScore = 0;
        foreach ($checks as $check) {
            $totalScore += $check['score'];
        }

        return (int) round($totalScore / count($checks));
    }

    /**
     * The alias a text makes in the row of a language, as the save makes it ({@see MultilingualHelper::aliasOf()}).
     *
     * @param string $text The text.
     * @param string $language The row's language.
     *
     * @return string The alias
     *
     * @since  1.0.0
     */
    protected function generateAlias(string $text, string $language): string
    {
        return MultilingualHelper::aliasOf(text: $text, langCode: $language);
    }

    /**
     * The characters an alias Joomla makes is written in: lowercase a to z and digits, joined by hyphens or
     * underscores; with Unicode Aliases on, as the save then keeps the text's own script, the lowercase letters and
     * the digits of every script, with their marks.
     *
     * @return string The pattern a clean alias matches.
     *
     * @since  3.0.1
     */
    private static function aliasPattern(): string
    {
        return (int) Factory::getApplication()->get('unicodeslugs', 0) === 1
            ? '/^[\p{Ll}\p{Lm}\p{Lo}\p{M}\p{Nd}_-]+$/u'
            : '/^[a-z0-9_-]+$/';
    }

    /**
     * Returns the number of words in a string.
     * @since  1.0.0
     */
    protected function word_count(string $html, bool $cleanHtml = true): int
    {
        // Use the cleaner to prepare text
        $cleanText = FrontendAlfaHelper::cleanContent($html, true, true, true);

        // If the text is empty after cleaning, return 0
        if ($cleanText === '') {
            return 0;
        }

        // Split the text into words
        $words = explode(' ', $cleanText);

        // Remove any empty entries
        $words = array_filter($words);

        // Return total word count
        return count($words);
    }
}
