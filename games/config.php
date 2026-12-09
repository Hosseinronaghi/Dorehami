<?php
declare(strict_types=1);

function game_catalog(): array
{
    return [
        'name_family'=>[
            'title'=>'اسم و فامیل','tagline'=>'کلاسیک، سریع و رقابتی','color'=>'violet','icon'=>'name-family','min'=>2,'max'=>20,
            'description'=>'دسته‌ها را با حرف انتخاب‌شده پر کنید و برای جواب‌های منحصربه‌فرد امتیاز بگیرید.',
            'settings'=>[
                'round_time'=>['زمان هر دور','number',90,30,300],
                'rounds_count'=>['تعداد دور','number',5,1,20],
                'scoring_mode'=>['امتیازدهی','select','auto',['auto'=>'خودکار','manual'=>'دستی']],
                'categories'=>['دسته‌بندی‌ها','textarea','اسم، فامیل، شهر، کشور، غذا، حیوان، رنگ، اشیا'],
                'finish_enabled'=>['فعال‌بودن «تمام کردم»','checkbox',1],
                'finish_grace'=>['فرصت اضافه پس از «تمام کردم» (ثانیه)','number',10,0,60],
                'first_finisher_bonus'=>['امتیاز تشویقی نفر اول','select','5',['0'=>'بدون امتیاز','5'=>'۵ امتیاز','10'=>'۱۰ امتیاز','15'=>'۱۵ امتیاز','20'=>'۲۰ امتیاز']],
                'word_validation_mode'=>['صحت‌سنجی واژه‌ها','select','local',['local'=>'قواعد داخلی و بررسی داور','ai_assist'=>'کمک هوش مصنوعی + تأیید داور','manual'=>'کاملاً دستی']],
            ],
        ],
        'spy'=>[
            'title'=>'جاسوس','tagline'=>'فریب، پرسش و استدلال','color'=>'orange','icon'=>'spy','min'=>3,'max'=>20,
            'description'=>'همه یک کلمه مشترک می‌بینند، جز جاسوس؛ او باید کلمه را کشف کند و لو نرود.',
            'settings'=>[
                'rounds_count'=>['تعداد دور','number',5,1,20],
                'spy_count_mode'=>['تعداد جاسوس','select','auto',['auto'=>'سیستمی','manual'=>'دستی']],
                'spy_count'=>['تعداد دستی جاسوس','number',1,1,5],
                'discussion_time'=>['زمان گفت‌وگو','number',300,60,900],
                'vote_time'=>['زمان رأی‌گیری','number',60,20,180],
                'topic_mode'=>['منبع کلمات','select','bank',['bank'=>'بانک آماده','custom'=>'کلمه دستی']],
                'custom_word'=>['کلمه دستی','text',''],
                'game_master_rotation'=>['مدیر بازی','select','ordered',['ordered'=>'ترتیبی','random'=>'تصادفی']],
            ],
        ],
        'dowr'=>[
            'title'=>'دور','tagline'=>'توضیح بده، حدس بزن، رکورد بزن','color'=>'cyan','icon'=>'dowr','min'=>2,'max'=>24,
            'description'=>'نسخه آنلاین و کامل بازی دور؛ یک نفر کلمه محرمانه را توضیح می‌دهد و تیمش در زمان محدود بیشترین کلمه را حدس می‌زند.',
            'settings'=>[
                'mode'=>['حالت بازی','select','individual',['individual'=>'انفرادی','team'=>'تیمی (تیم‌های دقیقاً دونفره)']],
                'turn_time'=>['زمان هر نوبت','number',90,30,180],
                'rounds_count'=>['تعداد دور کامل (هر بازیکن یک نوبت)','number',3,1,10],
                'difficulty'=>['درجه سختی','select','normal',['easy'=>'آسان','normal'=>'متوسط','hard'=>'سخت','mixed'=>'ترکیبی']],
                'category'=>['دسته کلمات','select','all',['all'=>'همه','general'=>'عمومی','cinema'=>'فیلم و سریال','music'=>'موسیقی','sport'=>'ورزش','objects'=>'اشیا','animals'=>'حیوانات','jobs'=>'مشاغل','funny'=>'خنده‌دار']],
                'content_mode'=>['منبع کلمات','select','bank',['bank'=>'بانک آماده','mixed'=>'بانک + کلمات دستی','custom'=>'فقط کلمات دستی']],
                'custom_words'=>['کلمات دستی؛ هر مورد در یک خط','textarea',''],
                'turn_order'=>['ترتیب نوبت','select','ordered',['ordered'=>'چرخشی ثابت بین تیم‌ها','random'=>'تصادفی (فقط حالت انفرادی)']],
                'correct_points'=>['امتیاز پاسخ درست','number',1,1,10],
                'pass_penalty'=>['جریمه رد کردن کلمه','number',0,0,5],
                'streak_bonus'=>['پاداش هر ۳ پاسخ درست پیاپی','number',1,0,5],
            ],
        ],
        'pantomime'=>[
            'title'=>'پانتومیم','tagline'=>'نمایش، خلاقیت و خنده','color'=>'green','icon'=>'pantomime','min'=>2,'max'=>24,
            'description'=>'کلمه را بدون صحبت اجرا کنید؛ تیم یا بازیکن مقابل باید آن را حدس بزند.',
            'settings'=>[
                'mode'=>['حالت بازی','select','individual',['individual'=>'فردی','team'=>'تیمی']],
                'turn_time'=>['زمان هر نوبت','number',90,30,240],
                'rounds_count'=>['تعداد نوبت برای هر نفر','number',2,1,10],
                'difficulty'=>['درجه سختی','select','normal',['easy'=>'آسان','normal'=>'معمولی','hard'=>'سخت']],
                'content_mode'=>['منبع کلمات','select','bank',['bank'=>'بانک آماده','custom'=>'دستی']],
                'custom_words'=>['کلمات دستی با ویرگول','text',''],
            ],
        ],
        'truth_dare'=>[
            'title'=>'جرأت و حقیقت','tagline'=>'هیجان، اعتماد و انتخاب','color'=>'pink','icon'=>'truth-dare','min'=>2,'max'=>24,
            'description'=>'بازیکن را با گردونه یا انتخاب تصادفی مشخص کنید و حقیقت یا جرأت را اجرا کنید.',
            'settings'=>[
                'selection_mode'=>['روش انتخاب بازیکن','select','wheel',['wheel'=>'گردونه منصفانه (همه یک‌بار)','random'=>'تصادفی بدون تکرار فوری']],
                'rounds_count'=>['تعداد نوبت','number',10,1,100],
                'level'=>['سطح سؤال‌ها','select','normal',['friendly'=>'دوستانه','normal'=>'معمولی','challenging'=>'چالشی','adult'=>'+۱۸']],
                'adult_enabled'=>['محتوای +۱۸','checkbox',0],
                'content_mode'=>['منبع سؤال و چالش','select','bank',['bank'=>'بانک آماده','mixed'=>'آماده + دستی','custom'=>'فقط دستی']],
                'custom_truths'=>['سؤال‌های حقیقت دستی، هر مورد در یک خط','textarea',''],
                'custom_dares'=>['جرأت‌های دستی، هر مورد در یک خط','textarea',''],
                'skip_penalty'=>['جریمه رد کردن','number',2,0,20],
                'turn_time'=>['زمان انجام','number',120,30,600],
            ],
        ],
        'mafia'=>[
            'title'=>'مافیا','tagline'=>'نقش مخفی و تحلیل گروهی','color'=>'navy','icon'=>'mafia','min'=>5,'max'=>24,
            'description'=>'مافیا ساده یا حرفه‌ای با گرداننده انسانی یا سیستمی، شب و روز و رأی‌گیری.',
            'settings'=>[
                'mode'=>['حالت نقش‌ها','select','simple',['simple'=>'ساده','professional'=>'حرفه‌ای']],
                'narrator_mode'=>['گرداننده','select','system',['system'=>'سیستمی','human'=>'انسانی']],
                'vote_mode'=>['رأی‌گیری','select','automatic',['automatic'=>'اتوماتیک','manual'=>'دستی']],
                'day_time'=>['زمان گفت‌وگوی روز','number',180,60,900],
                'night_time'=>['زمان شب','number',60,30,300],
                'vote_time'=>['زمان رأی‌گیری روز','number',60,20,180],
                'mafia_chat'=>['چت شب مافیا','checkbox',1],
            ],
        ],
        'twenty_questions'=>[
            'title'=>'بیست سؤال','tagline'=>'سؤال بپرس و حدس بزن','color'=>'purple','icon'=>'twenty','min'=>2,'max'=>16,
            'description'=>'یک نفر کلمه‌ای انتخاب می‌کند و دیگران با حداکثر بیست سؤال بله/خیر آن را حدس می‌زنند.',
            'settings'=>[
                'max_questions'=>['حداکثر سؤال','number',20,5,40],
                'round_time'=>['زمان هر دور','number',300,60,900],
                'chooser_mode'=>['انتخاب طراح کلمه','select','ordered',['ordered'=>'ترتیبی','random'=>'تصادفی']],
                'rounds_count'=>['تعداد دور','number',5,1,20],
            ],
        ],
        'lip_reading'=>[
            'title'=>'لب‌خوانی','tagline'=>'بخوان، اجرا کن، حدس بزن','color'=>'rose','icon'=>'lip-reading','min'=>2,'max'=>20,
            'description'=>'بازیکن جمله را بی‌صدا اجرا می‌کند و دیگران باید متن را از روی لب‌ها حدس بزنند.',
            'settings'=>[
                'turn_time'=>['زمان هر نوبت','number',90,30,240],
                'rounds_count'=>['تعداد نوبت','number',10,1,40],
                'difficulty'=>['سختی جمله‌ها','select','normal',['easy'=>'آسان','normal'=>'معمولی','hard'=>'سخت']],
            ],
        ],
        'complete_sentence'=>[
            'title'=>'جمله را کامل کن','tagline'=>'خلاقیت، شوخی و رأی‌گیری','color'=>'blue','icon'=>'complete','min'=>3,'max'=>24,
            'description'=>'همه یک جمله نیمه‌کاره را کامل می‌کنند و خلاقانه‌ترین پاسخ با رأی جمع برنده می‌شود.',
            'settings'=>[
                'write_time'=>['زمان نوشتن','number',90,30,300],
                'vote_time'=>['زمان رأی‌گیری','number',45,20,180],
                'rounds_count'=>['تعداد دور','number',5,1,20],
            ],
        ],
        'guess_image'=>[
            'title'=>'حدس تصویر','tagline'=>'نگاه کن و سریع حدس بزن','color'=>'teal','icon'=>'guess-image','min'=>2,'max'=>24,
            'description'=>'یک تصویر نمایش داده می‌شود و اولین حدس درست امتیاز می‌گیرد.',
            'settings'=>[
                'round_time'=>['زمان هر تصویر','number',45,15,180],
                'rounds_count'=>['تعداد تصویر','number',10,1,30],
                'difficulty'=>['سختی','select','normal',['easy'=>'آسان','normal'=>'معمولی','hard'=>'سخت']],
            ],
        ],
        'guess_song'=>[
            'title'=>'حدس آهنگ','tagline'=>'گوش کن و نام آهنگ را بگو','color'=>'red','icon'=>'guess-song','min'=>2,'max'=>24,
            'description'=>'یک بخش کوتاه صوتی پخش می‌شود؛ نام آهنگ یا خواننده را سریع حدس بزنید.',
            'settings'=>[
                'round_time'=>['زمان هر آهنگ','number',45,15,180],
                'rounds_count'=>['تعداد آهنگ','number',10,1,30],
                'answer_mode'=>['پاسخ قابل قبول','select','title',['title'=>'نام آهنگ','artist'=>'خواننده','either'=>'هرکدام']],
            ],
        ],
        'guess_movie'=>[
            'title'=>'حدس فیلم','tagline'=>'فیلم را از نشانه‌ها پیدا کن','color'=>'indigo','icon'=>'guess-movie','min'=>2,'max'=>24,
            'description'=>'از روی ایموجی، تصویر، دیالوگ یا توضیح کوتاه نام فیلم را حدس بزنید.',
            'settings'=>[
                'clue_types'=>['نوع نشانه‌ها','multicheck','emoji,description,quote,image',['emoji'=>'ایموجی','description'=>'توضیح','quote'=>'دیالوگ','image'=>'تصویر']],
                'round_time'=>['زمان هر فیلم','number',60,20,240],
                'rounds_count'=>['تعداد فیلم','number',10,1,30],
            ],
        ],
        'quiz'=>[
            'title'=>'کوییز','tagline'=>'دانش، سرعت و رقابت','color'=>'amber','icon'=>'quiz','min'=>2,'max'=>40,
            'description'=>'سؤال‌های چندگزینه‌ای در موضوع‌های مختلف با امتیاز سرعت و پاسخ درست.',
            'settings'=>[
                'category'=>['دسته‌بندی','select','general',['general'=>'عمومی','cinema'=>'سینما','sport'=>'ورزش','history'=>'تاریخ','science'=>'علم و فناوری']],
                'question_time'=>['زمان هر سؤال','number',30,10,120],
                'rounds_count'=>['تعداد سؤال','number',10,1,50],
                'speed_bonus'=>['امتیاز سرعت','checkbox',1],
            ],
        ],
    ];
}

function game_default_rules(string $slug): string
{
    return match ($slug) {
        'name_family' => 'پاسخ هر دسته باید با حرف دور آغاز شود. پاسخ تکراری ۵ امتیاز و پاسخ منحصربه‌فرد ۱۰ امتیاز دارد. داور می‌تواند نتیجه را اصلاح کند.',
        'spy' => 'نقش و کلمه محرمانه است. بازیکنان با پرسش‌های غیرمستقیم جاسوس را پیدا می‌کنند و جاسوس می‌تواند کلمه را حدس بزند.',
        'dowr' => 'در هر نوبت فقط یک واژه وجود دارد. همه افراد حاضر واژه را می‌بینند به‌جز حدس‌زن همان نوبت. یک دور کامل زمانی تمام می‌شود که همه بازیکنان یک‌بار توضیح‌دهنده شده باشند؛ بنابراین دو تیم دونفره در ۴ دور، ۱۶ نوبت و ۱۶ واژه دارند. نتیجه نهایی ابتدا بر اساس کمترین زمان مؤثر رتبه‌بندی می‌شود، سپس پاسخ صحیح بیشتر، رد کمتر، بهترین زنجیره و امتیاز.',
        'pantomime' => 'اجراکننده حق صحبت، نوشتن یا اشاره مستقیم به حروف کلمه را ندارد.',
        'truth_dare' => 'هر بازیکن می‌تواند چالش را انجام دهد یا با جریمه رد کند. احترام و رضایت همه بازیکنان الزامی است.',
        'mafia' => 'نقش‌ها محرمانه‌اند. تصمیم‌های شب، گفت‌وگوی روز و رأی‌گیری طبق تنظیمات گرداننده انجام می‌شود.',
        'twenty_questions' => 'سؤال‌ها باید پاسخ بله، خیر یا شاید داشته باشند و تعداد سؤال‌ها از سقف تعیین‌شده بیشتر نشود.',
        'lip_reading' => 'اجراکننده بدون صدا جمله را ادا می‌کند و دیگران متن را حدس می‌زنند.',
        'complete_sentence' => 'پاسخ‌ها تا آغاز رأی‌گیری مخفی می‌مانند و هر بازیکن به پاسخی غیر از پاسخ خودش رأی می‌دهد.',
        'guess_image' => 'اولین پاسخ درست برنده مرحله است. نوشتارهای هم‌معنی پذیرفته می‌شوند.',
        'guess_song' => 'بر اساس تنظیم اتاق، نام آهنگ، خواننده یا هر دو قابل قبول است.',
        'guess_movie' => 'نام فیلم را از روی نشانه نمایش‌داده‌شده حدس بزنید.',
        'quiz' => 'هر بازیکن یک‌بار پاسخ می‌دهد و در صورت فعال‌بودن، سرعت پاسخ امتیاز اضافه دارد.',
        default => 'به سایر بازیکنان احترام بگذارید و از افشای پاسخ یا نقش محرمانه خودداری کنید.',
    };
}

function game_meta(string $slug): array
{
    $all = game_catalog();
    $meta = $all[$slug] ?? [];
    if (!$meta) return [];
    $shared = [
        'rules'=>['قوانین بازی','textarea',game_default_rules($slug)],
    ];
    $meta['settings'] = array_merge($shared, $meta['settings'] ?? []);
    return $meta;
}

function game_default_settings(string $slug): array
{
    $meta = game_meta($slug);
    $out = [];
    foreach ($meta['settings'] ?? [] as $key=>$field) {
        $out[$key] = $field[2] ?? null;
    }
    return $out;
}

/**
 * UI blueprint for the room builder. Gameplay settings remain in game_catalog(),
 * while this layer controls how each game explains and groups those settings.
 */
function game_room_setup(string $slug): array
{
    $setups = [
        'name_family'=>[
            'intro'=>'دسته‌ها، زمان و روش داوری را قبل از دعوت مشخص کنید.',
            'player_hint'=>'برای دورهمی‌های کوچک و رقابت‌های پرجمعیت مناسب است.',
            'sections'=>[
                ['title'=>'ریتم مسابقه','description'=>'طول و تعداد دورها و پایان زودهنگام هر دور','icon'=>'clock','fields'=>['round_time','rounds_count','finish_enabled','finish_grace']],
                ['title'=>'داوری و امتیاز','description'=>'روش بررسی پاسخ‌ها و پاداش سرعت','icon'=>'trophy','fields'=>['scoring_mode','first_finisher_bonus','word_validation_mode']],
                ['title'=>'برگه پاسخ','description'=>'دسته‌هایی که همه باید با حرف دور کامل کنند','icon'=>'edit','fields'=>['categories']],
            ],
            'presets'=>[
                'quick'=>['title'=>'دست‌گرمی سریع','description'=>'۳ دور کوتاه برای شروع جمع','settings'=>['round_time'=>60,'rounds_count'=>3,'finish_grace'=>8,'first_finisher_bonus'=>'5']],
                'balanced'=>['title'=>'کلاسیک','description'=>'تعادل مناسب زمان و رقابت','recommended'=>true,'settings'=>[]],
                'competitive'=>['title'=>'رقابت جدی','description'=>'۸ دور سریع با پاداش بیشتر','settings'=>['round_time'=>75,'rounds_count'=>8,'finish_grace'=>5,'first_finisher_bonus'=>'10']],
            ],
        ],
        'spy'=>[
            'intro'=>'تعداد جاسوس، منبع کلمه و زمان بحث و رأی‌گیری را دقیق بچینید.',
            'player_hint'=>'از ۳ نفر شروع می‌شود؛ برای ۶ تا ۱۰ نفر جذاب‌تر است.',
            'sections'=>[
                ['title'=>'نقش‌های مخفی','description'=>'تعداد جاسوس و نحوه انتخاب مدیر هر دور','icon'=>'shield','fields'=>['spy_count_mode','spy_count','game_master_rotation']],
                ['title'=>'موضوع بازی','description'=>'کلمه دستی یک دور دارد و انتخاب‌کننده آن جاسوس نمی‌شود؛ برای چند دور بانک آماده را انتخاب کنید','icon'=>'filter','fields'=>['topic_mode','custom_word']],
                ['title'=>'زمان‌بندی','description'=>'تعداد دورها، گفت‌وگو و فرصت رأی','icon'=>'clock','fields'=>['rounds_count','discussion_time','vote_time']],
            ],
            'presets'=>[
                'quick'=>['title'=>'پرونده کوتاه','description'=>'۳ دور و گفت‌وگوی فشرده','settings'=>['rounds_count'=>3,'discussion_time'=>180,'vote_time'=>40]],
                'balanced'=>['title'=>'جاسوس کلاسیک','description'=>'تنظیم استاندارد برای بیشتر جمع‌ها','recommended'=>true,'settings'=>[]],
                'crowd'=>['title'=>'جمع بزرگ','description'=>'دو جاسوس و زمان بحث بیشتر','settings'=>['spy_count_mode'=>'manual','spy_count'=>2,'discussion_time'=>420,'vote_time'=>75]],
            ],
            'visibility'=>['spy_count'=>['spy_count_mode'=>['manual']],'custom_word'=>['topic_mode'=>['custom']]],
        ],
        'dowr'=>[
            'intro'=>'حالت فردی یا تیم دونفره، بانک واژه و فرمول امتیاز را تنظیم کنید.',
            'player_hint'=>'در حالت تیمی، تیم‌ها باید دقیقاً دونفره باشند.',
            'sections'=>[
                ['title'=>'ساختار رقابت','description'=>'فردی یا تیمی و ترتیب گردش نوبت‌ها','icon'=>'users','fields'=>['mode','turn_order']],
                ['title'=>'واژه‌ها','description'=>'سختی، دسته و منبع کلمات هر نوبت','icon'=>'filter','fields'=>['difficulty','category','content_mode','custom_words']],
                ['title'=>'زمان و امتیاز','description'=>'تعداد دور، فرصت توضیح و پاداش‌ها','icon'=>'trophy','fields'=>['turn_time','rounds_count','correct_points','pass_penalty','streak_bonus']],
            ],
            'presets'=>[
                'quick'=>['title'=>'دور سریع','description'=>'فردی، آسان و نوبت‌های یک‌دقیقه‌ای','settings'=>['mode'=>'individual','turn_time'=>60,'rounds_count'=>2,'difficulty'=>'easy','category'=>'general']],
                'balanced'=>['title'=>'تیمی دونفره','description'=>'قالب پیشنهادی اصلی بازی دور','recommended'=>true,'settings'=>['mode'=>'team','turn_order'=>'ordered']],
                'marathon'=>['title'=>'ماراتن واژه','description'=>'دورهای بیشتر و واژه‌های ترکیبی','settings'=>['mode'=>'team','turn_time'=>120,'rounds_count'=>5,'difficulty'=>'mixed','category'=>'all','streak_bonus'=>2]],
            ],
            'visibility'=>['turn_order'=>['mode'=>['individual']],'custom_words'=>['content_mode'=>['mixed','custom']]],
        ],
        'pantomime'=>[
            'intro'=>'نوع رقابت، دشواری کلمات و زمان اجرای هر نفر را انتخاب کنید.',
            'player_hint'=>'حالت تیمی با حداقل دو تیمِ دونفره شروع می‌شود.',
            'sections'=>[
                ['title'=>'نوع رقابت','description'=>'فردی یا تیمی و تعداد نوبت هر نفر','icon'=>'users','fields'=>['mode','rounds_count']],
                ['title'=>'اجرای هر نوبت','description'=>'زمان اجرا و سطح سختی کلمه','icon'=>'clock','fields'=>['turn_time','difficulty']],
                ['title'=>'بانک کلمات','description'=>'کلمات آماده یا فهرست اختصاصی شما','icon'=>'edit','fields'=>['content_mode','custom_words']],
            ],
            'presets'=>[
                'quick'=>['title'=>'اجرای سریع','description'=>'فردی با نوبت‌های یک‌دقیقه‌ای','settings'=>['mode'=>'individual','turn_time'=>60,'rounds_count'=>1,'difficulty'=>'easy']],
                'balanced'=>['title'=>'پانتومیم تیمی','description'=>'دو نوبت استاندارد برای هر نفر','recommended'=>true,'settings'=>['mode'=>'team']],
                'hard'=>['title'=>'بازیگر حرفه‌ای','description'=>'کلمات سخت و فرصت اجرای بیشتر','settings'=>['mode'=>'team','turn_time'=>120,'rounds_count'=>3,'difficulty'=>'hard']],
            ],
            'visibility'=>['custom_words'=>['content_mode'=>['custom']]],
        ],
        'truth_dare'=>[
            'intro'=>'فضای بازی را از دوستانه تا چالشی تنظیم کنید؛ محتوای بزرگسال فقط با تأیید صریح فعال می‌شود.',
            'player_hint'=>'هر بازیکن همیشه حق ردکردن چالش را دارد.',
            'sections'=>[
                ['title'=>'انتخاب و نوبت','description'=>'روش انتخاب بازیکن، تعداد نوبت و زمان انجام','icon'=>'users','fields'=>['selection_mode','rounds_count','turn_time']],
                ['title'=>'سطح و رضایت','description'=>'شدت سؤال‌ها و کنترل محتوای حساس','icon'=>'shield','fields'=>['level','adult_enabled','skip_penalty']],
                ['title'=>'سؤال‌ها و جرأت‌ها','description'=>'بانک آماده یا موارد نوشته‌شده توسط شما','icon'=>'edit','fields'=>['content_mode','custom_truths','custom_dares']],
            ],
            'presets'=>[
                'friendly'=>['title'=>'جمع دوستانه','description'=>'ملایم، بدون فشار و مناسب همه','settings'=>['level'=>'friendly','rounds_count'=>8,'skip_penalty'=>0,'turn_time'=>90]],
                'balanced'=>['title'=>'حقیقت یا جرأت','description'=>'تعادل پیشنهادی سؤال و چالش','recommended'=>true,'settings'=>[]],
                'challenge'=>['title'=>'چالش بیشتر','description'=>'نوبت‌های بیشتر، همچنان بدون محتوای +۱۸','settings'=>['level'=>'challenging','rounds_count'=>16,'turn_time'=>150,'skip_penalty'=>1]],
            ],
            'visibility'=>[
                'adult_enabled'=>['level'=>['adult']],
                'custom_truths'=>['content_mode'=>['mixed','custom']],
                'custom_dares'=>['content_mode'=>['mixed','custom']],
            ],
        ],
        'mafia'=>[
            'intro'=>'سناریو، گرداننده، رأی‌گیری و زمان شب و روز را پیش از تقسیم نقش‌ها مشخص کنید.',
            'player_hint'=>'حداقل ۵ نفر؛ برای نقش‌های حرفه‌ای جمع بزرگ‌تر پیشنهاد می‌شود.',
            'sections'=>[
                ['title'=>'سناریو و گرداننده','description'=>'سادگی نقش‌ها و مدیریت انسانی یا سیستمی','icon'=>'shield','fields'=>['mode','narrator_mode','mafia_chat']],
                ['title'=>'رأی‌گیری','description'=>'ثبت رأی توسط سیستم یا مدیریت دستی','icon'=>'check','fields'=>['vote_mode','vote_time']],
                ['title'=>'چرخه شب و روز','description'=>'فرصت گفت‌وگوی روز و تصمیم‌گیری شب','icon'=>'clock','fields'=>['day_time','night_time']],
            ],
            'presets'=>[
                'quick'=>['title'=>'مافیای سریع','description'=>'نقش‌های ساده و زمان‌های کوتاه','settings'=>['mode'=>'simple','narrator_mode'=>'system','day_time'=>120,'night_time'=>40,'vote_time'=>40]],
                'balanced'=>['title'=>'سناریوی کلاسیک','description'=>'مدیریت سیستمی و رأی‌گیری خودکار','recommended'=>true,'settings'=>[]],
                'pro'=>['title'=>'شب حرفه‌ای','description'=>'نقش‌های کامل با گرداننده انسانی','settings'=>['mode'=>'professional','narrator_mode'=>'human','vote_mode'=>'manual','day_time'=>300,'night_time'=>90]],
            ],
        ],
        'twenty_questions'=>[
            'intro'=>'سقف سؤال‌ها، زمان کشف پاسخ و ترتیب انتخاب طراح را تعیین کنید.',
            'player_hint'=>'برای جمع‌های کوچک و گفت‌وگومحور مناسب است.',
            'sections'=>[
                ['title'=>'قواعد پرسش','description'=>'تعداد سؤال‌های بله/خیر و زمان هر دور','icon'=>'help','fields'=>['max_questions','round_time']],
                ['title'=>'گردش بازی','description'=>'انتخاب طراح کلمه و تعداد دورها','icon'=>'users','fields'=>['chooser_mode','rounds_count']],
            ],
            'presets'=>[
                'quick'=>['title'=>'ده سؤال سریع','description'=>'کشف پاسخ در سه دقیقه','settings'=>['max_questions'=>10,'round_time'=>180,'rounds_count'=>3]],
                'balanced'=>['title'=>'بیست سؤال کلاسیک','description'=>'قالب اصلی با گردش ترتیبی','recommended'=>true,'settings'=>[]],
                'deep'=>['title'=>'کارآگاه صبور','description'=>'سؤال و زمان بیشتر برای موضوع‌های سخت','settings'=>['max_questions'=>30,'round_time'=>480,'rounds_count'=>6]],
            ],
        ],
        'lip_reading'=>[
            'intro'=>'سرعت نوبت‌ها و سختی جمله‌هایی را که باید بی‌صدا اجرا شوند انتخاب کنید.',
            'player_hint'=>'با هدفون یا صدای محیطی، لب‌خوانی جذاب‌تر می‌شود.',
            'sections'=>[
                ['title'=>'نوبت‌های لب‌خوانی','description'=>'زمان هر اجرا و تعداد کل نوبت‌ها','icon'=>'clock','fields'=>['turn_time','rounds_count']],
                ['title'=>'سطح جمله‌ها','description'=>'پیچیدگی عبارت‌های نمایشی','icon'=>'filter','fields'=>['difficulty']],
            ],
            'presets'=>[
                'quick'=>['title'=>'لب‌خوانی برق‌آسا','description'=>'جمله‌های آسان و نوبت کوتاه','settings'=>['turn_time'=>45,'rounds_count'=>6,'difficulty'=>'easy']],
                'balanced'=>['title'=>'دورهمی معمولی','description'=>'سرعت و سختی متعادل','recommended'=>true,'settings'=>[]],
                'hard'=>['title'=>'لب‌خوان حرفه‌ای','description'=>'عبارت‌های سخت با نوبت‌های بیشتر','settings'=>['turn_time'=>120,'rounds_count'=>16,'difficulty'=>'hard']],
            ],
        ],
        'complete_sentence'=>[
            'intro'=>'زمان نوشتن و رأی‌گیری را برای رقابت خلاقانهٔ جمع تنظیم کنید.',
            'player_hint'=>'حداقل ۳ نفر؛ پاسخ‌ها تا شروع رأی‌گیری ناشناس می‌مانند.',
            'sections'=>[
                ['title'=>'مرحله نوشتن','description'=>'فرصت تکمیل جمله و تعداد دورها','icon'=>'edit','fields'=>['write_time','rounds_count']],
                ['title'=>'رأی جمع','description'=>'مدت نمایش و انتخاب بهترین پاسخ','icon'=>'check','fields'=>['vote_time']],
            ],
            'presets'=>[
                'quick'=>['title'=>'بداهه سریع','description'=>'سه دور کوتاه و پرتحرک','settings'=>['write_time'=>45,'vote_time'=>25,'rounds_count'=>3]],
                'balanced'=>['title'=>'جمع خلاق','description'=>'زمان کافی برای نوشتن و رأی','recommended'=>true,'settings'=>[]],
                'writers'=>['title'=>'نویسنده‌ها','description'=>'فرصت بیشتر و هشت دور کامل','settings'=>['write_time'=>150,'vote_time'=>60,'rounds_count'=>8]],
            ],
        ],
        'guess_image'=>[
            'intro'=>'تعداد تصویرها، سختی و فرصت حدس‌زدن هر تصویر را مشخص کنید.',
            'player_hint'=>'اولین پاسخ درست امتیاز سرعت بیشتری می‌گیرد.',
            'sections'=>[
                ['title'=>'نمایش تصویر','description'=>'تعداد مرحله‌ها و مدت مشاهده و حدس','icon'=>'eye','fields'=>['round_time','rounds_count']],
                ['title'=>'سختی محتوا','description'=>'وضوح و دشواری سرنخ‌های تصویری','icon'=>'filter','fields'=>['difficulty']],
            ],
            'presets'=>[
                'quick'=>['title'=>'فلش تصویری','description'=>'تصاویر آسان و زمان کوتاه','settings'=>['round_time'=>25,'rounds_count'=>6,'difficulty'=>'easy']],
                'balanced'=>['title'=>'چالش تصویر','description'=>'ده تصویر با سختی معمولی','recommended'=>true,'settings'=>[]],
                'hard'=>['title'=>'چشم تیزبین','description'=>'پانزده تصویر سخت','settings'=>['round_time'=>60,'rounds_count'=>15,'difficulty'=>'hard']],
            ],
        ],
        'guess_song'=>[
            'intro'=>'تعداد قطعه‌ها، فرصت شنیدن و اینکه نام آهنگ یا خواننده پذیرفته شود را تعیین کنید.',
            'player_hint'=>'پاسخ سریع‌تر امتیاز بیشتری دارد.',
            'sections'=>[
                ['title'=>'پخش آهنگ','description'=>'تعداد قطعه‌ها و فرصت پاسخ هر مرحله','icon'=>'clock','fields'=>['round_time','rounds_count']],
                ['title'=>'پاسخ قابل قبول','description'=>'عنوان آهنگ، خواننده یا هرکدام','icon'=>'check','fields'=>['answer_mode']],
            ],
            'presets'=>[
                'quick'=>['title'=>'حدس سه‌سوته','description'=>'شش قطعه و پاسخ سریع','settings'=>['round_time'=>25,'rounds_count'=>6,'answer_mode'=>'either']],
                'balanced'=>['title'=>'موزیک‌باز','description'=>'ده قطعه با پاسخ عنوان آهنگ','recommended'=>true,'settings'=>[]],
                'expert'=>['title'=>'آهنگ‌شناس','description'=>'پانزده قطعه و فقط نام خواننده','settings'=>['round_time'=>35,'rounds_count'=>15,'answer_mode'=>'artist']],
            ],
        ],
        'guess_movie'=>[
            'intro'=>'نوع سرنخ‌های فیلم، تعداد مرحله‌ها و زمان پاسخ را انتخاب کنید.',
            'player_hint'=>'می‌توانید چند نوع سرنخ را هم‌زمان فعال کنید.',
            'sections'=>[
                ['title'=>'سرنخ‌های سینمایی','description'=>'ایموجی، توضیح، دیالوگ یا تصویر','icon'=>'sparkle','fields'=>['clue_types']],
                ['title'=>'زمان مسابقه','description'=>'تعداد فیلم‌ها و فرصت حدس هرکدام','icon'=>'clock','fields'=>['round_time','rounds_count']],
            ],
            'presets'=>[
                'emoji'=>['title'=>'فقط ایموجی','description'=>'شش فیلم سریع با سرنخ ایموجی','settings'=>['clue_types'=>'emoji','round_time'=>40,'rounds_count'=>6]],
                'balanced'=>['title'=>'سینمای ترکیبی','description'=>'همهٔ سرنخ‌ها و ده فیلم','recommended'=>true,'settings'=>[]],
                'quotes'=>['title'=>'دیالوگ‌باز','description'=>'دیالوگ و توضیح برای حرفه‌ای‌ها','settings'=>['clue_types'=>'quote,description','round_time'=>75,'rounds_count'=>12]],
            ],
        ],
        'quiz'=>[
            'intro'=>'موضوع سؤال‌ها، سرعت پاسخ و تعداد مرحله‌های مسابقه را تنظیم کنید.',
            'player_hint'=>'از دو نفر تا مسابقه‌های بزرگ ۴۰نفره پشتیبانی می‌شود.',
            'sections'=>[
                ['title'=>'موضوع مسابقه','description'=>'بانک سؤال متناسب با علاقهٔ جمع','icon'=>'filter','fields'=>['category']],
                ['title'=>'ساختار کوییز','description'=>'تعداد سؤال، زمان پاسخ و امتیاز سرعت','icon'=>'trophy','fields'=>['question_time','rounds_count','speed_bonus']],
            ],
            'presets'=>[
                'quick'=>['title'=>'کوییز سریع','description'=>'پنج سؤال با پاسخ ۲۰ثانیه‌ای','settings'=>['question_time'=>20,'rounds_count'=>5,'speed_bonus'=>1]],
                'balanced'=>['title'=>'مسابقه عمومی','description'=>'ده سؤال متعادل با امتیاز سرعت','recommended'=>true,'settings'=>[]],
                'marathon'=>['title'=>'جام دانستنی‌ها','description'=>'بیست سؤال و فرصت بیشتر','settings'=>['question_time'=>45,'rounds_count'=>20,'speed_bonus'=>1]],
            ],
        ],
    ];

    $setup = $setups[$slug] ?? ['intro'=>'تنظیمات اختصاصی بازی را انتخاب کنید.','player_hint'=>'','sections'=>[],'presets'=>[]];
    $defaults = game_default_settings($slug);
    unset($defaults['rules']);
    foreach ($setup['presets'] as &$preset) {
        $preset['settings'] = array_replace($defaults, $preset['settings'] ?? []);
    }
    unset($preset);
    return $setup;
}

function game_setting_help(string $slug, string $key): string
{
    $specific = [
        'name_family.categories'=>'با «،» یا رفتن به خط بعد جدا کنید؛ موارد تکراری حذف می‌شوند.',
        'name_family.word_validation_mode'=>'هوش مصنوعی فقط پیشنهاد می‌دهد و تصمیم نهایی با داور است.',
        'spy.spy_count_mode'=>'حالت سیستمی با توجه به تعداد افراد جاسوس تعیین می‌کند.',
        'spy.custom_word'=>'این کلمه فقط برای بازیکنان غیرجاسوس نمایش داده می‌شود.',
        'dowr.mode'=>'در حالت تیمی هر تیم باید دقیقاً دو عضو فعال داشته باشد.',
        'dowr.rounds_count'=>'هر دور کامل یعنی همهٔ بازیکنان یک‌بار توضیح‌دهنده شوند.',
        'dowr.custom_words'=>'هر واژه را در یک خط جداگانه بنویسید.',
        'pantomime.rounds_count'=>'این تعداد برای هر بازیکن جداگانه محاسبه می‌شود.',
        'truth_dare.adult_enabled'=>'فعال‌سازی فقط برای جمع بزرگسال و با رضایت همه مجاز است.',
        'truth_dare.custom_truths'=>'هر سؤال را در یک خط جداگانه وارد کنید.',
        'truth_dare.custom_dares'=>'هر چالش را در یک خط جداگانه وارد کنید.',
        'mafia.narrator_mode'=>'گرداننده انسانی مراحل را کنترل می‌کند؛ حالت سیستمی ساده‌تر است.',
        'guess_movie.clue_types'=>'حداقل یک نوع سرنخ باید فعال بماند.',
        'quiz.speed_bonus'=>'هرچه پاسخ درست زودتر ثبت شود، امتیاز بیشتری می‌گیرد.',
    ];
    if (isset($specific[$slug.'.'.$key])) return $specific[$slug.'.'.$key];
    return match ($key) {
        'rounds_count'=>'تعداد مرحله‌هایی که پیش از نمایش نتیجه انجام می‌شود.',
        'round_time','turn_time','discussion_time','vote_time','day_time','night_time','write_time','question_time'=>'زمان بر حسب ثانیه است.',
        'content_mode','topic_mode'=>'بانک آماده برای شروع سریع‌تر پیشنهاد می‌شود.',
        default=>'',
    };
}

/** @return array<string,mixed> */
function normalize_game_room_settings(string $slug, array $posted, int $maxPlayers): array
{
    $meta = game_meta($slug);
    if (!$meta) throw new RuntimeException('بازی انتخاب‌شده معتبر نیست.');
    $settings = game_default_settings($slug);
    foreach ($meta['settings'] as $key=>$field) {
        $type = (string)($field[1] ?? 'text');
        $value = array_key_exists($key,$posted) ? $posted[$key] : ($settings[$key] ?? null);
        if($type!=='multicheck'&&!is_scalar($value)&&$value!==null)throw new RuntimeException('نوع مقدار تنظیم «'.(string)$field[0].'» معتبر نیست.');
        if ($type === 'number') {
            $value = max((int)($field[3] ?? 0), min((int)($field[4] ?? PHP_INT_MAX), (int)$value));
        } elseif ($type === 'checkbox') {
            $value = !empty($value) ? 1 : 0;
        } elseif ($type === 'select') {
            $options = array_keys($field[3] ?? []);
            $value = in_array((string)$value,$options,true) ? (string)$value : (string)$field[2];
        } elseif ($type === 'multicheck') {
            $options = array_keys($field[3] ?? []);
            $submitted = is_array($value) ? $value : explode(',',(string)$value);
            $selected = array_values(array_intersect($options,array_map('strval',array_filter($submitted,'is_scalar'))));
            $value = implode(',',$selected ?: array_values(array_intersect($options,explode(',',(string)$field[2]))));
        } else {
            $value = clean_text(is_scalar($value) ? (string)$value : '', $type === 'textarea' ? 2000 : 500);
        }
        $settings[$key] = $value;
    }

    if ($slug === 'name_family') {
        $categories = array_values(array_filter(array_map('trim',preg_split('/[،,\r\n]+/u',(string)$settings['categories']) ?: [])));
        if (count(array_unique($categories)) < 2) throw new RuntimeException('برای اسم و فامیل دست‌کم دو دستهٔ پاسخ وارد کنید.');
    }
    if ($slug === 'spy') {
        if($settings['topic_mode']==='custom')$settings['rounds_count']=1;
        if ($settings['spy_count_mode'] === 'manual') $settings['spy_count'] = min((int)$settings['spy_count'],max(1,$maxPlayers-1));
        if ($settings['topic_mode'] === 'custom' && mb_strlen(trim((string)$settings['custom_word'])) < 2) throw new RuntimeException('برای حالت دستی جاسوس، کلمهٔ محرمانه را وارد کنید.');
    }
    if ($slug === 'dowr') {
        if ($settings['mode'] === 'team') $settings['turn_order'] = 'ordered';
        if ($settings['content_mode'] === 'custom') {
            $words = array_values(array_filter(array_map('trim',preg_split('/[،,\r\n]+/u',(string)$settings['custom_words']) ?: [])));
            if (count(array_unique($words)) < 3) throw new RuntimeException('برای حالت کاملاً دستی دور، دست‌کم سه واژه وارد کنید.');
        }
    }
    if ($slug === 'pantomime' && $settings['content_mode'] === 'custom') {
        $words = array_values(array_filter(array_map('trim',preg_split('/[،,\r\n]+/u',(string)$settings['custom_words']) ?: [])));
        if (count(array_unique($words)) < 3) throw new RuntimeException('برای پانتومیم دستی، دست‌کم سه کلمه وارد کنید.');
    }
    if ($slug === 'truth_dare') {
        if ($settings['level'] === 'adult' && empty($settings['adult_enabled'])) throw new RuntimeException('برای سطح +۱۸ باید تأیید محتوای بزرگسال را صریحاً فعال کنید.');
        if ($settings['level'] !== 'adult') $settings['adult_enabled'] = 0;
        if ($settings['content_mode'] === 'custom' && (trim((string)$settings['custom_truths']) === '' || trim((string)$settings['custom_dares']) === '')) {
            throw new RuntimeException('در حالت دستی، دست‌کم یک حقیقت و یک جرأت وارد کنید.');
        }
    }
    return $settings;
}
