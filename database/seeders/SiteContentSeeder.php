<?php

namespace Database\Seeders;

use App\Models\HeroSlide;
use App\Models\NavItem;
use App\Models\TopBarMessage;
use App\Support\Markdown;
use Illuminate\Database\Seeder;

/**
 * Seeds the navigation, top bar and hero carousel with the copy the storefront
 * shipped with, so a fresh install looks exactly like the static frontend.
 * Safe to re-run: it only fills tables that are still empty.
 */
class SiteContentSeeder extends Seeder
{
    public function run(): void
    {
        if (NavItem::query()->doesntExist()) {
            $this->seedNavigation();
        }

        if (TopBarMessage::query()->doesntExist()) {
            $this->seedTopBar();
        }

        if (HeroSlide::query()->doesntExist()) {
            $this->seedHeroSlides();
        }
    }

    private function seedHeroSlides(): void
    {
        $slides = [
            [
                'theme' => 'sage',
                'eyebrow' => 'لطلاب العلم',
                'title' => 'طلب العلم يبدأ بكتاب',
                'subtitle' => 'آلاف الكتب الإسلامية من المكتبات ودور النشر الموثوقة',
                'note' => 'توصيل لكل المدن',
                'cta' => 'تصفّح الكتب',
                'href' => '#',
            ],
            [
                'theme' => 'festive',
                'eyebrow' => 'للمكتبات والبائعين',
                'title' => 'افتح متجرك على كتابك',
                'subtitle' => 'اعرض كتبك لطلاب العلم وأدر مبيعاتك من لوحة واحدة',
                'note' => 'ابدأ البيع خلال دقائق',
                'cta' => 'ابدأ البيع',
                'href' => '#',
            ],
            [
                'theme' => 'winter',
                'eyebrow' => 'للطلاب والمشايخ',
                'title' => 'المتون والشروح',
                'subtitle' => 'طبعات محققة وشروح معتمدة في مختلف العلوم',
                'note' => null,
                'cta' => 'تصفّح المجموعة',
                'href' => '#',
            ],
        ];

        $palettes = [
            ['e9ddcb', '5c4a33'],
            ['d8c7ae', '4a3a28'],
            ['f1e7d8', '6b563d'],
            ['cbb79d', '3d3022'],
        ];
        $colors = ['#e9ddcb', '#d8c7ae', '#f1e7d8', '#cbb79d'];
        $turns = [-6, 3, -3, 6];

        foreach ($slides as $position => $slide) {
            $heroSlide = HeroSlide::query()->create($slide + [
                'is_visible' => true,
                'position' => $position,
            ]);

            foreach ($palettes as $bookPosition => [$bg, $fg]) {
                $number = $position * 4 + $bookPosition + 1;

                $heroSlide->books()->create([
                    'title' => 'كتاب '.$number,
                    'image' => "https://placehold.co/300x450/{$bg}/{$fg}?text=Book+{$number}",
                    'color' => $colors[$bookPosition],
                    'rotation' => $turns[$bookPosition],
                    'position' => $bookPosition,
                ]);
            }
        }
    }

    private function seedNavigation(): void
    {
        $link = fn (string $label) => ['label' => $label, 'href' => null];

        $items = [
            [
                'label' => 'القرآن وعلومه',
                'groups' => [
                    ['title' => 'التفسير', 'links' => ['التفسير الكامل', 'تفسير آيات الأحكام', 'التفسير الموضوعي', 'التفاسير الميسرة', 'أصول التفسير']],
                    ['title' => 'علوم القرآن', 'links' => ['علوم القرآن', 'أسباب النزول', 'الناسخ والمنسوخ', 'إعجاز القرآن', 'رسم المصحف']],
                    ['title' => 'المصاحف والتلاوة', 'links' => ['المصاحف', 'القراءات', 'التجويد', 'أحكام التلاوة']],
                ],
                'promo' => [
                    'title' => 'المصحف الشريف',
                    'text' => 'نسخ معتمدة بخط واضح وأحكام تجويد.',
                    'cta' => 'تصفّح المصاحف',
                    'href' => '#',
                ],
            ],
            [
                'label' => 'الحديث وعلومه',
                'groups' => [
                    ['title' => 'المصادر', 'links' => ['الصحيحان', 'السنن', 'المسانيد', 'الموطآت']],
                    ['title' => 'الشروح', 'links' => ['شروح الصحيحين', 'شروح السنن', 'الأربعونيات']],
                    ['title' => 'علوم الحديث', 'links' => ['مصطلح الحديث', 'الجرح والتعديل', 'تخريج الحديث']],
                ],
            ],
            [
                'label' => 'الفقه وأصوله',
                'groups' => [
                    ['title' => 'المذاهب', 'links' => ['الفقه الحنفي', 'الفقه المالكي', 'الفقه الشافعي', 'الفقه الحنبلي']],
                    ['title' => 'الأصول والقواعد', 'links' => ['أصول الفقه', 'القواعد الفقهية', 'مقاصد الشريعة']],
                    ['title' => 'الأبواب والفروع', 'links' => ['العبادات', 'المعاملات', 'فقه الأسرة', 'الفتاوى']],
                ],
            ],
            [
                'label' => 'العقيدة',
                'groups' => [
                    ['links' => ['التوحيد', 'أسماء الله وصفاته', 'الفرق والملل', 'العقيدة السلفية', 'الردود والمناظرات']],
                ],
            ],
            [
                'label' => 'اللغة العربية',
                'groups' => [
                    ['links' => ['النحو', 'الصرف', 'البلاغة', 'الإعراب', 'المعاجم', 'الأدب العربي']],
                ],
            ],
            [
                'label' => 'السيرة والتاريخ',
                'groups' => [
                    ['links' => ['السيرة النبوية', 'الصحابة والتابعون', 'الخلافة والتاريخ', 'تاريخ الأندلس', 'تراجم العلماء']],
                ],
            ],
            [
                'label' => 'المتون والشروح',
                'groups' => [
                    ['links' => ['متون الحديث', 'متون الفقه', 'متون النحو', 'متون العقيدة', 'الشروح والحواشي']],
                ],
            ],
            [
                'label' => 'الأطفال',
                'groups' => [
                    ['links' => ['قصص الأنبياء', 'السيرة للأطفال', 'القرآن للأطفال', 'آداب وأخلاق', 'أنشطة تعليمية']],
                ],
            ],
            [
                'label' => 'المناهج الدراسية',
                'groups' => [
                    ['links' => ['مناهج المعاهد', 'المستويات التمهيدية', 'المستويات المتقدمة', 'كتب الاختبارات', 'أوراق العمل']],
                ],
            ],
            ['label' => 'المكتبات', 'href' => '/stores'],
            [
                'label' => 'للبائعين',
                'groups' => [
                    ['title' => 'ابدأ البيع', 'links' => ['افتح متجرك', 'كيف تبيع على كتابك', 'العمولات والدفع', 'دليل البائع']],
                    ['title' => 'إدارة المتجر', 'links' => ['لوحة التحكم', 'إدارة المخزون', 'الطلبات والشحن', 'التقارير']],
                ],
                'promo' => [
                    'title' => 'أنت مكتبة أو دار نشر؟',
                    'text' => 'اعرض كتبك لطلاب العلم وابدأ البيع اليوم.',
                    'cta' => 'افتح متجرك',
                    'href' => '#',
                ],
            ],
            [
                'label' => 'العروض',
                'groups' => [
                    ['title' => 'مختارات', 'links' => ['عروض الموسم', 'خصم 15% على المختارات', 'عروض المتون والشروح']],
                    ['title' => 'تصفّح', 'links' => ['عروض الكتب الإلكترونية', 'صفقات الأسبوع', 'عرض كل العروض']],
                ],
            ],
        ];

        foreach ($items as $position => $item) {
            $navItem = NavItem::create([
                'label' => $item['label'],
                'href' => $item['href'] ?? null,
                'is_visible' => true,
                'position' => $position,
                'promo_title' => $item['promo']['title'] ?? null,
                'promo_text' => $item['promo']['text'] ?? null,
                'promo_cta' => $item['promo']['cta'] ?? null,
                'promo_href' => $item['promo']['href'] ?? null,
            ]);

            foreach ($item['groups'] ?? [] as $groupPosition => $group) {
                $navGroup = $navItem->groups()->create([
                    'title' => $group['title'] ?? null,
                    'position' => $groupPosition,
                ]);

                foreach ($group['links'] as $linkPosition => $label) {
                    $navGroup->links()->create($link($label) + ['position' => $linkPosition]);
                }
            }
        }
    }

    private function seedTopBar(): void
    {
        $messages = [
            '**خصم 15%** على [مختارات طلاب العلم](#) هذا الأسبوع',
            '[للبائعين](#): **افتح متجرك** اليوم على كتابك',
        ];

        foreach ($messages as $position => $markdown) {
            TopBarMessage::create([
                'markdown' => $markdown,
                'content' => Markdown::toInlineHtml($markdown),
                'is_active' => true,
                'position' => $position,
            ]);
        }
    }
}
