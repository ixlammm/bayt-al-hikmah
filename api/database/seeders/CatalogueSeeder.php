<?php

namespace Database\Seeders;

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\HeroSlide;
use App\Models\HeroSlideBook;
use App\Models\Library;
use App\Models\NavItem;
use App\Models\NavLink;
use App\Support\LibraryLinkPlatform;
use Illuminate\Database\Seeder;

/**
 * Seeds the categories the storefront menu points at, wires existing menu
 * entries to them, and fills a small demo catalogue. Safe to re-run: categories
 * are matched by slug, navigation is only backfilled when empty, and the demo
 * books are only created while the table is empty.
 */
class CatalogueSeeder extends Seeder
{
    /** @var array<int, array{name: string, slug: string}> */
    private const CATEGORIES = [
        ['name' => 'التفسير الكامل', 'slug' => 'tafsir-kamil'],
        ['name' => 'تفسير آيات الأحكام', 'slug' => 'tafsir-ayat-al-ahkam'],
        ['name' => 'التفسير الموضوعي', 'slug' => 'tafsir-mawdui'],
        ['name' => 'التفاسير الميسرة', 'slug' => 'tafasir-muyassara'],
        ['name' => 'أصول التفسير', 'slug' => 'usul-al-tafsir'],
        ['name' => 'علوم القرآن', 'slug' => 'ulum-al-quran'],
        ['name' => 'أسباب النزول', 'slug' => 'asbab-al-nuzul'],
        ['name' => 'الناسخ والمنسوخ', 'slug' => 'al-nasikh-wal-mansukh'],
        ['name' => 'إعجاز القرآن', 'slug' => 'ijaz-al-quran'],
        ['name' => 'رسم المصحف', 'slug' => 'rasm-al-mushaf'],
        ['name' => 'المصاحف', 'slug' => 'masahif'],
        ['name' => 'القراءات', 'slug' => 'qiraat'],
        ['name' => 'التجويد', 'slug' => 'tajwid'],
        ['name' => 'أحكام التلاوة', 'slug' => 'ahkam-al-tilawa'],
        ['name' => 'الصحيحان', 'slug' => 'sahihan'],
        ['name' => 'السنن', 'slug' => 'sunan'],
        ['name' => 'المسانيد', 'slug' => 'masanid'],
        ['name' => 'الموطآت', 'slug' => 'muwattaat'],
        ['name' => 'شروح الصحيحين', 'slug' => 'shuruh-al-sahihayn'],
        ['name' => 'شروح السنن', 'slug' => 'shuruh-al-sunan'],
        ['name' => 'الأربعونيات', 'slug' => 'arbainiyyat'],
        ['name' => 'مصطلح الحديث', 'slug' => 'mustalah-al-hadith'],
        ['name' => 'الجرح والتعديل', 'slug' => 'al-jarh-wal-tadil'],
        ['name' => 'تخريج الحديث', 'slug' => 'takhrij-al-hadith'],
        ['name' => 'الفقه الحنفي', 'slug' => 'fiqh-hanafi'],
        ['name' => 'الفقه المالكي', 'slug' => 'fiqh-maliki'],
        ['name' => 'الفقه الشافعي', 'slug' => 'fiqh-shafii'],
        ['name' => 'الفقه الحنبلي', 'slug' => 'fiqh-hanbali'],
        ['name' => 'أصول الفقه', 'slug' => 'usul-al-fiqh'],
        ['name' => 'القواعد الفقهية', 'slug' => 'qawaid-fiqhiyya'],
        ['name' => 'مقاصد الشريعة', 'slug' => 'maqasid-al-sharia'],
        ['name' => 'العبادات', 'slug' => 'ibadat'],
        ['name' => 'المعاملات', 'slug' => 'muamalat'],
        ['name' => 'فقه الأسرة', 'slug' => 'fiqh-al-usra'],
        ['name' => 'الفتاوى', 'slug' => 'fatawa'],
        ['name' => 'التوحيد', 'slug' => 'tawhid'],
        ['name' => 'أسماء الله وصفاته', 'slug' => 'asma-wa-sifat'],
        ['name' => 'الفرق والملل', 'slug' => 'al-firaq-wal-milal'],
        ['name' => 'العقيدة السلفية', 'slug' => 'aqida-salafiyya'],
        ['name' => 'الردود والمناظرات', 'slug' => 'al-rudud-wal-munazarat'],
        ['name' => 'النحو', 'slug' => 'nahw'],
        ['name' => 'الصرف', 'slug' => 'sarf'],
        ['name' => 'البلاغة', 'slug' => 'balagha'],
        ['name' => 'الإعراب', 'slug' => 'irab'],
        ['name' => 'المعاجم', 'slug' => 'maajim'],
        ['name' => 'الأدب العربي', 'slug' => 'al-adab-al-arabi'],
        ['name' => 'السيرة النبوية', 'slug' => 'sira-nabawiyya'],
        ['name' => 'الصحابة والتابعون', 'slug' => 'al-sahaba-wal-tabiun'],
        ['name' => 'الخلافة والتاريخ', 'slug' => 'al-khilafa-wal-tarikh'],
        ['name' => 'تاريخ الأندلس', 'slug' => 'tarikh-al-andalus'],
        ['name' => 'تراجم العلماء', 'slug' => 'tarajim-al-ulama'],
        ['name' => 'متون الحديث', 'slug' => 'mutun-al-hadith'],
        ['name' => 'متون الفقه', 'slug' => 'mutun-al-fiqh'],
        ['name' => 'متون النحو', 'slug' => 'mutun-al-nahw'],
        ['name' => 'متون العقيدة', 'slug' => 'mutun-al-aqida'],
        ['name' => 'الشروح والحواشي', 'slug' => 'shuruh-wal-hawashi'],
        ['name' => 'قصص الأنبياء', 'slug' => 'qisas-al-anbiya'],
        ['name' => 'السيرة للأطفال', 'slug' => 'al-sira-lil-atfal'],
        ['name' => 'القرآن للأطفال', 'slug' => 'al-quran-lil-atfal'],
        ['name' => 'آداب وأخلاق', 'slug' => 'adab-wa-akhlaq'],
        ['name' => 'أنشطة تعليمية', 'slug' => 'anshita-talimiyya'],
        ['name' => 'مناهج المعاهد', 'slug' => 'manahij-al-maahid'],
        ['name' => 'المستويات التمهيدية', 'slug' => 'mustawayat-tamhidiyya'],
        ['name' => 'المستويات المتقدمة', 'slug' => 'mustawayat-mutaqaddima'],
        ['name' => 'كتب الاختبارات', 'slug' => 'kutub-al-ikhtibarat'],
        ['name' => 'أوراق العمل', 'slug' => 'awraq-al-amal'],
        ['name' => 'عروض الموسم', 'slug' => 'seasonal-offers'],
        ['name' => 'خصم 15% على المختارات', 'slug' => 'selected-15-off'],
        ['name' => 'عروض المتون والشروح', 'slug' => 'mutun-offers'],
        ['name' => 'عروض الكتب الإلكترونية', 'slug' => 'ebooks-offers'],
        ['name' => 'صفقات الأسبوع', 'slug' => 'weekly-deals'],
        ['name' => 'عرض كل العروض', 'slug' => 'all-offers'],
    ];

    public function run(): void
    {
        $this->seedCategories();
        $this->linkNavigation();

        if (Book::query()->doesntExist()) {
            $this->seedDemoCatalogue();
        }

        $this->seedHeroBooks();
    }

    /**
     * On a fresh install the hero slides are created before the demo books,
     * so point their empty shelves at real published books afterwards.
     */
    private function seedHeroBooks(): void
    {
        if (HeroSlideBook::query()->exists()) {
            return;
        }

        $slides = HeroSlide::query()->ordered()->get();
        $books = Book::query()->published()->orderByDesc('id')->limit(24)->get();

        if ($slides->isEmpty() || $books->isEmpty()) {
            return;
        }

        $colors = ['#e9ddcb', '#d8c7ae', '#f1e7d8', '#cbb79d'];
        $turns = [-6, 3, -3, 6];

        foreach ($slides as $slideIndex => $slide) {
            $count = min(4, $books->count());

            for ($slot = 0; $slot < $count; $slot++) {
                $book = $books->get(($slideIndex * 4 + $slot) % $books->count());

                $slide->books()->create([
                    'book_id' => $book->id,
                    'color' => $colors[$slot % count($colors)],
                    'rotation' => $turns[$slot % count($turns)],
                    'position' => $slot,
                ]);
            }
        }
    }

    private function seedCategories(): void
    {
        foreach (self::CATEGORIES as $position => $category) {
            Category::query()->updateOrCreate(
                ['slug' => $category['slug']],
                ['name' => $category['name'], 'position' => $position]
            );
        }
    }

    /**
     * Every catalogue leaf in the seeded menu becomes a link to its category.
     * Seller pages keep their own href because they are not book categories.
     */
    private function linkNavigation(): void
    {
        $categories = Category::query()->get()->keyBy('name');

        NavLink::query()
            ->whereNull('category_id')
            ->get()
            ->each(function (NavLink $link) use ($categories) {
                if ($category = $categories->get($link->label)) {
                    $link->update(['category_id' => $category->id]);
                }
            });

        NavItem::query()
            ->whereNull('category_id')
            ->get()
            ->each(function (NavItem $item) use ($categories) {
                if ($category = $categories->get($item->label)) {
                    $item->update(['category_id' => $category->id]);
                }
            });
    }

    private function seedDemoCatalogue(): void
    {
        $libraries = [
            'maarif' => $this->createLibrary([
                'name' => 'مكتبة المعارف',
                'slug' => 'al-maarif-library',
                'picture' => 'https://placehold.co/160x160/e9ddcb/5c4a33?text=M',
                'banner' => 'https://placehold.co/1200x300/d8c7ae/4a3a28?text=Al+Maarif',
                'has_physical_location' => true,
                'physical_location' => 'الرياض، حي الملز، شارع الأحساء',
                'email' => 'hello@almaarif.test',
                'phone' => '+966500000001',
                'show_contact_details' => true,
                'is_verified' => true,
                'is_partner' => true,
                'links' => [
                    'https://twitter.com/almaarif',
                    'https://instagram.com/almaarif',
                    'https://maps.google.com/?q=Al+Maarif+Library+Riyadh',
                ],
            ]),
            'athar' => $this->createLibrary([
                'name' => 'دار الأثر',
                'slug' => 'dar-al-athar',
                'picture' => 'https://placehold.co/160x160/d8c7ae/4a3a28?text=A',
                'banner' => 'https://placehold.co/1200x300/e3d4bf/5c4a33?text=Dar+Al+Athar',
                'has_physical_location' => true,
                'physical_location' => 'جدة، حي الروضة',
                'email' => 'orders@daralathar.test',
                'show_contact_details' => true,
                'is_verified' => true,
                'is_partner' => false,
                'links' => ['https://www.daralathar.test', 'https://facebook.com/daralathar'],
            ]),
            'talib' => $this->createLibrary([
                'name' => 'مكتبة طالب العلم',
                'slug' => 'talib-al-ilm',
                'picture' => 'https://placehold.co/160x160/cbb79d/3d3022?text=T',
                'banner' => null,
                'has_physical_location' => false,
                'physical_location' => null,
                'email' => 'salem@talibalilm.test',
                'phone' => null,
                'show_contact_details' => false,
                'is_verified' => false,
                'is_partner' => true,
                'links' => ['https://wa.me/966500000009'],
            ]),
        ];

        $books = [
            [
                'library' => 'maarif',
                'category' => 'tafsir-kamil',
                'title' => 'تفسير القرآن العظيم',
                'authors' => ['ابن كثير'],
                'volumes_count' => 4,
                'paper_quality' => 'شاموا فاخر',
                'verifier' => 'سامي بن محمد السلامة',
                'details' => 'طبعة مشكولة بالكامل، مع فهرس آيات وفهرس موضوعات في آخر كل مجلد.',
                'book_index' => 'المجلد الأول: الفاتحة - البقرة … المجلد الرابع: الناس',
                'extra' => ['tafsir-mawdui', 'shuruh-wal-hawashi'],
            ],
            [
                'library' => 'athar',
                'category' => 'tafasir-muyassara',
                'title' => 'تيسير الكريم الرحمن في تفسير كلام المنان',
                'authors' => ['عبد الرحمن بن ناصر السعدي'],
                'volumes_count' => 1,
                'paper_quality' => 'ورق أبيض',
                'verifier' => null,
                'details' => 'تفسير ميسر يجمع بين المعنى واللغة، مناسب للمبتدئين في التفسير.',
                'book_index' => 'سورة الفاتحة، سورة البقرة … سورة الناس',
                'extra' => ['tafasir-muyassara'],
            ],
            [
                'library' => 'maarif',
                'category' => 'sahihan',
                'title' => 'صحيح البخاري',
                'authors' => ['محمد بن إسماعيل البخاري'],
                'volumes_count' => 3,
                'paper_quality' => 'شاموا',
                'verifier' => 'محمد زهير بن ناصر الناصر',
                'details' => 'مخرّج على نسخ معتمدة، مع ترقيم الكتب والأبواب والأحاديث.',
                'book_index' => 'بدء الوحي، الإيمان، العلم … كتاب التوحيد',
                'extra' => ['mutun-al-hadith'],
            ],
            [
                'library' => 'talib',
                'category' => 'mutun-al-hadith',
                'title' => 'عمدة الأحكام من كلام خير الأنام',
                'authors' => ['عبد الغني بن عبد الواحد المقدسي'],
                'volumes_count' => 1,
                'paper_quality' => 'ورق مصقول',
                'verifier' => 'محمود الأرناؤوط',
                'details' => 'متن مختصر في الأحاديث الفقهية، مشكول ومخرّج.',
                'book_index' => 'كتاب الطهارة، الصلاة، الزكاة … كتاب القضاء',
                'extra' => ['mutun-al-fiqh', 'ibadat'],
            ],
            [
                'library' => 'athar',
                'category' => 'fiqh-hanbali',
                'title' => 'منار السبيل في شرح الدليل',
                'authors' => ['إبراهيم بن ضويان'],
                'volumes_count' => 2,
                'paper_quality' => 'شاموا',
                'verifier' => 'تحقيق مجموعة من العلماء',
                'details' => 'شرح على متن الدليل في الفقه الحنبلي، مقارن مع أدلة المسائل.',
                'book_index' => 'الطهارة، الصلاة، الزكاة، الصيام، الحج … الجهاد',
                'extra' => ['fiqh-al-usra', 'muamalat'],
            ],
            [
                'library' => 'talib',
                'category' => 'tawhid',
                'title' => 'كتاب التوحيد الذي هو حق الله على العبيد',
                'authors' => ['محمد بن عبد الوهاب'],
                'volumes_count' => 1,
                'paper_quality' => 'ورق أبيض',
                'verifier' => null,
                'details' => 'متن في التوحيد ونواقض الإسلام، مع أسئلة للمراجعة.',
                'book_index' => 'باب فضل التوحيد، باب الخوف من الشرك … باب ما جاء في السحر',
                'extra' => ['mutun-al-aqida', 'aqida-salafiyya'],
            ],
            [
                'library' => 'maarif',
                'category' => 'mutun-al-nahw',
                'title' => 'متن الآجرومية',
                'authors' => ['عبد الله بن محمد بن آجروم'],
                'volumes_count' => 1,
                'paper_quality' => 'ورق مصقول',
                'verifier' => 'خالد بن عبد الله الأزهري',
                'details' => 'متن مختصر في النحو، مع إعراب الأمثلة وحاشية توضيحية.',
                'book_index' => 'الكلام، الإعراب، علامات الإعراب … الممنوع من الصرف',
                'extra' => ['nahw', 'mutun-al-nahw'],
            ],
            [
                'library' => 'athar',
                'category' => 'al-khilafa-wal-tarikh',
                'title' => 'البداية والنهاية',
                'authors' => ['ابن كثير'],
                'volumes_count' => 8,
                'paper_quality' => 'شاموا',
                'verifier' => 'عبد الله بن عبد المحسن التركي',
                'details' => 'تاريخ عام من بدء الخلق إلى نهاية القرن الثامن الهجري.',
                'book_index' => 'المجلد الأول: بدء الخلق … المجلد الثامن: الفتن والملاحم',
                'extra' => ['tarikh-al-andalus', 'al-sahaba-wal-tabiun'],
            ],
            [
                'library' => 'maarif',
                'category' => 'aqida-salafiyya',
                'title' => 'العقيدة الواسطية',
                'authors' => ['ابن تيمية'],
                'volumes_count' => 1,
                'paper_quality' => 'ورق أبيض',
                'verifier' => 'أشرف بن عبد المقصود',
                'details' => 'رسالة في أصول اعتقاد أهل السنة والجماعة، مع تعليقات مختصرة.',
                'book_index' => 'أصول الإيمان، أسماء الله وصفاته، الإيمان باليوم الآخر',
                'extra' => ['mutun-al-aqida', 'asma-wa-sifat'],
            ],
            [
                'library' => 'talib',
                'category' => 'al-sira-lil-atfal',
                'title' => 'السيرة النبوية للأطفال',
                'authors' => ['فريق بيت الحكمة'],
                'volumes_count' => 1,
                'paper_quality' => 'ورق مقوى مصور',
                'verifier' => null,
                'details' => 'حكايات مصورة من سيرة النبي ﷺ بأسلوب مبسط مناسب للأطفال.',
                'book_index' => 'المولد، النشأة، البعثة، الهجرة … فتح مكة',
                'extra' => ['sira-nabawiyya', 'qisas-al-anbiya'],
            ],
        ];

        foreach ($books as $position => $data) {
            $book = Book::query()->create([
                'library_id' => $libraries[$data['library']]->id,
                'category_id' => Category::query()->where('slug', $data['category'])->value('id'),
                'title' => $data['title'],
                'volumes_count' => $data['volumes_count'],
                'quantity' => 10,
                'paper_quality' => $data['paper_quality'],
                'verifier' => $data['verifier'],
                'details' => $data['details'],
            ]);

            foreach ($data['authors'] as $authorPosition => $name) {
                $author = Author::query()->firstOrCreate(['display_name' => $name]);

                $book->authors()->create([
                    'author_id' => $author->id,
                    'name' => $author->display_name,
                    'position' => $authorPosition,
                ]);
            }

            foreach (array_filter(array_map('trim', explode('…', $data['book_index']))) as $indexPosition => $title) {
                $book->indexNodes()->create([
                    'title' => $title,
                    'position' => $indexPosition,
                ]);
            }

            $extra = Category::query()
                ->whereIn('slug', array_diff($data['extra'], [$data['category']]))
                ->pluck('id')
                ->all();

            if ($extra !== []) {
                $book->categories()->sync($extra);
            }

            $book->images()->create([
                'path' => 'https://placehold.co/300x450/'.($position % 2 === 0 ? 'e9ddcb/5c4a33' : 'd8c7ae/4a3a28').'?text=Book+'.($position + 1),
                'position' => 0,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createLibrary(array $attributes): Library
    {
        $links = $attributes['links'] ?? [];
        unset($attributes['links']);

        $library = Library::query()->firstOrCreate(
            ['slug' => $attributes['slug']],
            $attributes
        );

        foreach ($links as $position => $url) {
            $library->links()->create([
                'url' => $url,
                'platform' => LibraryLinkPlatform::detect($url),
                'position' => $position,
            ]);
        }

        return $library;
    }
}
