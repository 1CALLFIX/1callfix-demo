<?php

namespace App\Services\Ai;

/**
 * The free way to fill a form by voice: rules only, no AI, no cost (owner 2026-12-05: "make the free reader smarter").
 * Used when ANTHROPIC_API_KEY is not set, or when the AI call fails.
 *
 * From the words the phone heard it fills:
 *  - amounts said as words, in English, Telugu or Hindi ("two thousand five hundred", "రెండు వేల ఐదు వందలు",
 *    "ढाई हज़ार", "2.5k" → 2500);
 *  - the price (the amount next to "rupees" / "₹" / "per day", otherwise the biggest amount);
 *  - numbers named by what they count ("3 pieces" → stock, "2 adults", "5 seater", "deposit 10000", "1200 sq ft" …);
 *  - veg / egg / non-veg from the dish ("chicken" → non-veg, "egg" → egg, "paneer" → veg);
 *  - any choice or tick whose name was said (a category, "diesel", "manual", "2 BHK", "with breakfast" …);
 *  - the name: what was said before the first number, without "rupees", "non-veg" and the like.
 * Only fields the form has are filled, and VoiceItemReader::clean() still checks every value against the form.
 */
class PlainVoiceReader
{
    private const NUM = '\d[\d,]*(?:\.\d+)?';

    /** Number words: English, Hindi, Telugu. */
    private const UNITS = [
        'zero' => 0, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7,
        'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12, 'thirteen' => 13, 'fourteen' => 14,
        'fifteen' => 15, 'sixteen' => 16, 'seventeen' => 17, 'eighteen' => 18, 'nineteen' => 19, 'twenty' => 20,
        'thirty' => 30, 'forty' => 40, 'fourty' => 40, 'fifty' => 50, 'sixty' => 60, 'seventy' => 70, 'eighty' => 80,
        'ninety' => 90,
        // Hindi
        'एक' => 1, 'दो' => 2, 'तीन' => 3, 'चार' => 4, 'पांच' => 5, 'पाँच' => 5, 'छह' => 6, 'छः' => 6, 'सात' => 7,
        'आठ' => 8, 'नौ' => 9, 'दस' => 10, 'ग्यारह' => 11, 'बारह' => 12, 'तेरह' => 13, 'चौदह' => 14, 'पंद्रह' => 15,
        'पन्द्रह' => 15, 'सोलह' => 16, 'सत्रह' => 17, 'अठारह' => 18, 'उन्नीस' => 19, 'बीस' => 20, 'पच्चीस' => 25,
        'तीस' => 30, 'चालीस' => 40, 'पचास' => 50, 'साठ' => 60, 'सत्तर' => 70, 'अस्सी' => 80, 'नब्बे' => 90,
        "\u{0921}\u{0947}\u{0922}\u{093C}" => 1.5, 'ढाई' => 2.5, // डेढ़, ढाई
        // Telugu
        'ఒకటి' => 1, 'ఒక' => 1, 'రెండు' => 2, 'మూడు' => 3, 'నాలుగు' => 4, 'ఐదు' => 5, 'ఆరు' => 6, 'ఏడు' => 7,
        'ఎనిమిది' => 8, 'తొమ్మిది' => 9, 'పది' => 10, 'పదకొండు' => 11, 'పన్నెండు' => 12, 'పదమూడు' => 13,
        'పద్నాలుగు' => 14, 'పదిహేను' => 15, 'పదహారు' => 16, 'పదిహేడు' => 17, 'పద్దెనిమిది' => 18, 'పంతొమ్మిది' => 19,
        'ఇరవై' => 20, 'ముప్పై' => 30, 'నలభై' => 40, 'యాభై' => 50, 'అరవై' => 60, 'డెబ్బై' => 70, 'ఎనభై' => 80,
        'తొంభై' => 90, 'ఒకటిన్నర' => 1.5, 'రెండున్నర' => 2.5,
    ];

    private const MULTIPLIERS = [
        'hundred' => 100, 'hundreds' => 100, 'thousand' => 1000, 'thousands' => 1000, 'lakh' => 100000,
        'lakhs' => 100000, 'lac' => 100000, 'lacs' => 100000, 'crore' => 10000000, 'crores' => 10000000,
        'sau' => 100, 'hazar' => 1000, 'hazaar' => 1000, 'hajar' => 1000,
        'सौ' => 100, "\u{0939}\u{091C}\u{093C}\u{093E}\u{0930}" => 1000, 'हजार' => 1000, 'लाख' => 100000,
        "\u{0915}\u{0930}\u{094B}\u{0921}\u{093C}" => 10000000, // हज़ार, करोड़
        'వంద' => 100, 'వందలు' => 100, 'వందల' => 100, 'నూరు' => 100, 'నూట' => 100, 'వెయ్యి' => 1000, 'వేలు' => 1000,
        'వేల' => 1000, 'లక్ష' => 100000, 'లక్షలు' => 100000, 'లక్షల' => 100000, 'కోటి' => 10000000, 'కోట్లు' => 10000000,
    ];

    /** A single small number word ("two") becomes a digit only before one of these, so "One Plus" stays a name. */
    private const COUNTED = '/^(?:pieces?|pcs|nos|units?|items?|rooms?|adults?|persons?|people|members|children|child|kids?'
        .'|seats?|seater|tickets?|passes|beds?|cots?|cars?|km|kms|kg|kgs|kilos?|grams?|litres?|liters?|ltr|ml|dozens?'
        .'|packs?|packets?|boxes|box|pairs?|sets?|bhk|days?|nights?|months?|years?|hours?|percent|rupees?|rs\.?'
        .'|రూపాయలు|రూపాయి|रुपये|रुपए|'.self::STOCK_INDIC.')$/iu';

    /**
     * Stock said in Telugu or Hindi ("5 పీసులు", "ఐదు ముక్కలు", "10 नग", "स्टॉक 20"), also how Google writes "pieces"
     * in Telugu and Hindi letters. Owner 2026-12-05: Telugu sellers still had to type the stock by hand.
     */
    private const STOCK_INDIC = 'పీసులు|పీసెస్|పీస్|పీసు|ముక్కలు|ముక్క|యూనిట్లు|యూనిట్స్|యూనిట్|ఐటమ్స్|ఐటంలు|ఐటమ్లు'
        .'|पीसेस|पीस|नग|यूनिट्स|यूनिट|आइटम्स|आइटम';

    /**
     * Numbers named by what they count: field key => [words said before the number, words said after it, number pattern].
     * Applied only when the form has that field (as a number).
     */
    private const LABELLED = [
        'stock' => ['stock|quantity|qty|స్టాక్|స్టాకు|నిల్వ|स्टॉक|स्टाक',
            'pieces|piece|pcs|pc|nos|units|unit|items|item|in stock|stock|qty|'.self::STOCK_INDIC.'|స్టాక్|స్టాకు|स्टॉक'],
        'rooms' => ['', 'rooms|room'],
        'adults' => ['', 'adults|adult|persons|person|people|members'],
        'children' => ['', 'children|child|kids|kid'],
        'ticket_count' => ['', 'tickets|ticket|passes'],
        'floating' => ['standing|floating', 'standing|floating'],
        'seating' => ['seating|capacity', 'people|persons|guests|members|seating|capacity|chairs'],
        'parking' => ['parking(?: for)?', 'cars|car'],
        'deposit' => ['deposit|advance', 'deposit|advance'],
        'maintenance' => ['maintenance', 'maintenance'],
        'area' => ['', 'sq\.? ?ft|sqft|sft|square feet|square foot|sq\.? ?yards?|square yards?|gaj|yards|sq\.? ?m|square met(?:er|re)s?'],
        'seats' => ['', 'seats|seat|seater'],
        'km' => ['', 'km|kms|kilomet(?:er|re)s?'],
        'price_hour' => ['', 'per hour|an hour|a hour|hourly|per hr'],
        'weekend_price' => ['weekend(?: price| rate)?|saturday(?: and)? sunday', ''],
        'discount' => ['discount', '%|percent|per cent'],
        'year' => ['model|year', 'model', '(?:19[5-9]\d|20[0-4]\d)'],
    ];

    /** The main amount: the number next to one of these words. */
    private const MONEY_BEFORE = '₹|rs\.?|rupees|price|rate|rent|cost|fee';
    private const MONEY_AFTER = 'rupees|rupee|rs\.?|₹|\/-|per (?:day|night|month|piece|plate|person|head|kg)|a (?:day|night|month)'
        .'|only|రూపాయలు|రూపాయి|రూపాయల|रुपये|रुपए|रुपया';

    /** Units of a product's size, by what people say. Only units the shop's list has are used. */
    private const UNIT_WORDS = [
        'g' => 'g|gm|gms|gram|grams|grm', 'kg' => 'kg|kgs|kilo|kilos|kilogram|kilograms',
        'ml' => 'ml|millilit(?:re|er)s?', 'l' => 'l|ltr|lt|litre|litres|liter|liters', 'm' => 'm|mtr|met(?:re|er)s?',
        'pair' => 'pairs?', 'set' => 'sets?', 'pack' => 'packs?|packets?', 'dozen' => 'dozens?', 'box' => 'box|boxes',
        'piece' => 'pieces?|pcs|pc',
    ];

    private const NON_VEG = 'non[\s-]?veg|nonveg|chicken|mutton|fish|prawns?|shrimps?|crabs?|meat|keema|kheema|beef|pork|lamb|goat|kodi|chepa|royyalu|mamsam';
    private const NON_VEG_INDIC = 'చికెన్|మటన్|చేప|రొయ్య|కోడి|మాంసం|చికెను|चिकन|मटन|मछली|मांस|गोश्त|कीमा|झींगा';
    private const EGG = 'eggs?|omelette|omelet|anda|bhurji';
    private const EGG_INDIC = 'గుడ్డు|గుడ్ల|ఎగ్|अंडा|अंडे|आमलेट';
    private const VEG = 'veg|vegetarian|paneer';
    private const VEG_INDIC = 'పనీర్|పన్నీర్|వెజ్|శాకాహార|पनीर|शाकाहारी|वेज';

    /** Words dropped from the start or end of a name. */
    private const FILLER = 'rupees?|rs\.?|₹|\/-|only|price|rate|cost|is|at|for|of|and|with|included|including|the|a|per'
        .'|non[\s-]?veg(?: item)?|nonveg|pure veg|vegetarian|veg item|రూపాయలు|రూపాయి|रुपये|रुपए';

    /** Short words kept in capitals in a name. */
    private const CAPITALS = ['ac', 'tv', 'led', 'lcd', 'bhk', 'usb', 'hd', 'xl', 'xxl', 'gb', 'tb', 'kg', 'ml', 'cc', '4g', '5g'];

    /** @return list<array<string, mixed>> */
    public function read(array $form, string $words): array
    {
        $words = $this->numberWords($this->nativeDigits($words));
        $parts = ($form['many'] ?? false)
            // A list: one item per comma (not inside 2,500), new line, "next", "and then", తర్వాత, फिर.
            ? preg_split('/\s*(?:(?<!\d),|,(?!\d)|[;\n]|(?<![\p{L}])(?:next|and then|తర్వాత|తరువాత|फिर)(?![\p{L}\p{M}]))\s*/iu', $words)
            : [$words];

        $items = [];
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part !== '' && ($item = $this->readOne($form['fields'], $part)) !== []) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private function readOne(array $fields, string $said): array
    {
        $item = [];
        $w = $said; // numbers taken out are replaced by a § mark, so the name is what comes before the first one
        $strip = [];

        // Size of a product ("5 kg"), before stock so "2 pieces" is stock when the form has stock.
        if ($this->has($fields, 'unit_value', 'number') && $this->has($fields, 'unit', 'choice')) {
            foreach ($fields['unit']['options'] ?? [] as $key => $label) {
                if (isset($fields['stock']) && mb_strtolower((string) $key) === 'piece') {
                    continue;
                }
                $unitWords = self::UNIT_WORDS[mb_strtolower((string) $key)] ?? preg_quote(mb_strtolower((string) $label), '/');
                if ($m = $this->take($w, '/(?<![\p{L}\d.,])('.self::NUM.')\s*(?:'.$unitWords.')(?![\p{L}])/iu')) {
                    $item['unit_value'] = $this->number($m[1]);
                    $item['unit'] = (string) $key;
                    break;
                }
            }
        }

        foreach (self::LABELLED as $key => $label) {
            if (! $this->has($fields, $key, 'number')) {
                continue;
            }
            [$before, $after] = $label;
            $num = $label[2] ?? self::NUM;
            // \p{M}: Telugu and Hindi words end in vowel signs, so "పీసు" must not stop inside "పీసులు".
            $m = ($after !== '' ? $this->take($w, '/(?<![\p{L}\p{M}\d.,])('.$num.')\s*(?:'.$after.')(?![\p{L}\p{M}])/iu') : null)
                ?? ($before !== '' ? $this->take($w, '/(?<![\p{L}\p{M}\d])(?:'.$before.')\s*(?:is|of|:|-|=)?\s*('.$num.')(?!\d)/iu') : null);
            if ($m) {
                $item[$key] = $this->number($m[1]);
            }
        }

        if ($this->has($fields, 'beds', 'text')
            && ($m = $this->take($w, '/(?<![\p{L}\d])(\d+)\s*(king|queen|double|single|twin)?(?:\s*size)?\s*(?:beds?|cots?)(?![\p{L}])/iu'))) {
            $n = (int) $m[1];
            $item['beds'] = $n.(($m[2] ?? '') !== '' ? ' '.mb_strtolower($m[2]) : '').($n === 1 ? ' bed' : ' beds');
        }

        // The main amount (price, rent, seats of a hall …): next to "rupees" / "₹" / "per day", else the biggest number left.
        $main = collect($fields)->filter(fn ($f) => $f['type'] === 'number' && ! empty($f['main']))->keys()->first();
        if ($main !== null && ! isset($item[$main])) {
            $m = $this->take($w, '/(?<![\p{L}\d.,])('.self::NUM.')\s*(?:'.self::MONEY_AFTER.')(?![\p{L}\p{M}])/iu')
                ?? $this->take($w, '/(?<![\p{L}\d])(?:'.self::MONEY_BEFORE.')\s*(?:is|of|:|-|=)?\s*('.self::NUM.')(?!\d)/iu');
            if (! $m && preg_match_all('/(?<![\p{L}\d.,])'.self::NUM.'(?![\d\p{L}])/u', $w, $all)) {
                $biggest = collect($all[0])->sortByDesc(fn ($n) => (float) str_replace(',', '', $n))->first();
                $m = $this->take($w, '/(?<![\p{L}\d.,])('.preg_quote($biggest, '/').')(?![\d\p{L}])/u');
            }
            if ($m) {
                $item[$main] = $this->number($m[1]);
            }
        }

        $plain = $this->plain($said);
        foreach ($fields as $key => $f) {
            if (isset($item[$key])) {
                continue;
            }
            if ($key === 'food_type' && $f['type'] === 'choice') {
                $item[$key] = $this->foodType($said);
            } elseif ($f['type'] === 'choice' && $key !== 'unit') {
                $best = $this->bestOption($f['options'] ?? [], $plain);
                if ($best !== null) {
                    $item[$key] = $best[0];
                    // "… diesel manual" leaves the name; a category or kind of hall may be part of it ("Sri Rama Function Hall").
                    if (! in_array($key, ['category', 'type'], true)) {
                        $strip[] = $best[1];
                    }
                }
            } elseif ($f['type'] === 'multi') {
                $found = [];
                foreach ($f['options'] ?? [] as $option => $label) {
                    if ($this->bestOption([$option => $label], $plain)) {
                        $found[] = (string) $option;
                    }
                }
                $item[$key] = $found ?: null;
            } elseif ($f['type'] === 'bool') {
                $item[$key] = $this->yesNo($key, $said);
            } elseif ($f['type'] === 'date' && preg_match('/immediate(?:ly)?|ready to move|from today|available now|right now/iu', $said)) {
                $item[$key] = now()->timezone('Asia/Kolkata')->toDateString();
            }
        }

        $nameKey = collect($fields)->filter(fn ($f) => $f['type'] === 'text' && ! empty($f['main']))->keys()->first();
        if ($nameKey !== null) {
            $cut = mb_strpos($w, '§');
            $name = $this->tidyName($cut === false ? $w : mb_substr($w, 0, $cut), $strip);
            if ($name === '') {
                $name = $this->tidyName(str_replace('§', ' ', $w), $strip);
            }
            if ($name !== '') {
                $item[$nameKey] = $name;
            }
        }

        return array_filter($item, fn ($v) => $v !== null && $v !== []);
    }

    private function has(array $fields, string $key, string $type): bool
    {
        return ($fields[$key]['type'] ?? null) === $type;
    }

    /** Finds the pattern in $w, marks it as used (§) and returns its groups. */
    private function take(string &$w, string $pattern): ?array
    {
        if (! preg_match($pattern, $w, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $w = substr_replace($w, ' § ', $m[0][1], strlen($m[0][0]));

        return array_map(fn ($g) => $g[0], $m);
    }

    private function number(string $digits): int|float
    {
        $v = (float) str_replace(',', '', $digits);

        return floor($v) === $v ? (int) $v : $v;
    }

    /** ० – ९ and ౦ – ౯ → 0 – 9; ज़ ड़ ढ़ written as one character → the same as two. */
    private function nativeDigits(string $s): string
    {
        $map = ["\u{095B}" => "\u{091C}\u{093C}", "\u{095C}" => "\u{0921}\u{093C}", "\u{095D}" => "\u{0922}\u{093C}"];
        for ($d = 0; $d <= 9; $d++) {
            $map[mb_chr(0x0966 + $d)] = (string) $d;
            $map[mb_chr(0x0C66 + $d)] = (string) $d;
        }

        return strtr($s, $map);
    }

    /** "two thousand five hundred" → "2500", "2.5k" → "2500", "fifteen hundred" → "1500", "ఐదు వందలు" → "500". */
    public function numberWords(string $s): string
    {
        $s = preg_replace('/(?<![\p{L}])(twenty|thirty|fou?rty|fifty|sixty|seventy|eighty|ninety)-(one|two|three|four|five|six|seven|eight|nine)(?![\p{L}])/iu', '$1 $2', $s);
        $s = preg_replace_callback('/(?<![\p{L}\d.,])(\d+(?:\.\d+)?)\s?k(?![\p{L}\d])/iu', fn ($m) => $this->format((float) $m[1] * 1000), $s);

        $tokens = preg_split('/(\s+)/u', (string) $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $out = '';
        $n = count($tokens);
        for ($i = 0; $i < $n;) {
            $run = trim($tokens[$i]) === '' ? null : $this->numberRun($tokens, $i);
            if ($run === null) {
                $out .= $tokens[$i++];

                continue;
            }
            [$value, $end, $tail] = $run;
            $out .= $this->format($value).$tail;
            $i = $end;
        }

        return $out;
    }

    /** @return array{0: float, 1: int, 2: string}|null value, index after the run, punctuation that followed it */
    private function numberRun(array $tokens, int $i): ?array
    {
        $n = count($tokens);
        $total = 0.0;
        $current = 0.0;
        $count = 0;
        $multiplied = false;
        $end = $i;
        $tail = '';
        for ($j = $i; $j < $n; $j++) {
            $token = $tokens[$j];
            if (trim($token) === '') {
                continue;
            }
            $bare = rtrim($token, '.,;:!?');
            $word = mb_strtolower($bare);
            $punctuation = substr($token, strlen($bare));
            $next = $this->nextWord($tokens, $j);
            if (isset(self::UNITS[$word])) {
                $current += self::UNITS[$word];
            } elseif (isset(self::MULTIPLIERS[$word])) {
                $times = self::MULTIPLIERS[$word];
                if ($times === 100) {
                    $current = ($current ?: 1) * 100;
                } else {
                    $total += ($current ?: 1) * $times;
                    $current = 0;
                }
                $multiplied = true;
            } elseif ($count === 0 && $punctuation === '' && preg_match('/^\d+(?:\.\d+)?$/', $word) && isset(self::MULTIPLIERS[$next])) {
                $current = (float) $word;
            } elseif ($punctuation === '' && in_array($word, ['and', 'a', 'और'], true)
                && (isset(self::MULTIPLIERS[$next]) || ($count > 0 && isset(self::UNITS[$next])))) {
                continue; // "a thousand", "two thousand and five hundred"
            } else {
                break;
            }
            $count++;
            $end = $j + 1;
            $tail = $punctuation;
            if ($punctuation !== '') {
                break;
            }
        }
        if ($count === 0) {
            return null;
        }
        $value = $total + $current;
        if ($count === 1 && ! $multiplied && $value < 10 && ! preg_match(self::COUNTED, $this->nextWord($tokens, $end - 1))) {
            return null;
        }

        return [$value, $end, $tail];
    }

    private function nextWord(array $tokens, int $j): string
    {
        for ($k = $j + 1, $n = count($tokens); $k < $n; $k++) {
            if (trim($tokens[$k]) !== '') {
                return mb_strtolower(rtrim($tokens[$k], '.,;:!?'));
            }
        }

        return '';
    }

    private function format(float $v): string
    {
        $v = round($v, 2);

        return floor($v) === $v ? (string) (int) $v : (string) $v;
    }

    /** Lower case, "+ & , / -" and "and" as spaces: "Breakfast + dinner" and "breakfast and dinner" read the same. */
    private function plain(string $s): string
    {
        $s = mb_strtolower($s);
        $s = preg_replace(['/[+&,\/\-_›>()]/u', '/(?<![\p{L}])and(?![\p{L}])/u', '/\s+/u'], [' ', ' ', ' '], $s);

        return ' '.trim((string) $s).' ';
    }

    /**
     * The option whose name was said; the longest name wins ("Breakfast + dinner" over "With breakfast").
     *
     * @return array{0: string, 1: string}|null option key, the phrase heard
     */
    private function bestOption(array $options, string $plain): ?array
    {
        $best = null;
        foreach ($options as $key => $label) {
            $label = (string) $label;
            $names = [$label, (string) $key];
            if (str_contains($label, '›')) {
                $names[] = trim((string) last(explode('›', $label)));
            }
            foreach ($names as $name) {
                $phrase = trim(preg_replace('/^with /u', '', trim($this->plain($name))));
                if (mb_strlen($phrase) < 2 || preg_match('/^[\d\s]+$/', $phrase) || in_array($phrase, ['other', 'others', 'none', 'any', 'yes', 'no', 'all'], true)) {
                    continue;
                }
                $stem = preg_replace('/(?<=\p{L}{3})e?s$/u', '', $phrase);
                $pattern = '/(?<![\p{L}\p{M}\d])(?:'.preg_quote($phrase, '/').'|'.preg_quote($stem, '/').'(?:e?s)?)(?![\p{L}\p{M}\d])/u';
                if (preg_match($pattern, $plain) && ($best === null || mb_strlen($phrase) > mb_strlen($best[1]))) {
                    $best = [(string) $key, $phrase];
                }
            }
        }

        return $best;
    }

    private function foodType(string $said): ?string
    {
        $is = fn (string $latin, string $indic) => preg_match('/(?<![\p{L}])(?:'.$latin.')(?![\p{L}])/iu', $said)
            || preg_match('/(?<![\p{L}\p{M}])(?:'.$indic.')/u', $said);

        return match (true) {
            $is(self::NON_VEG, self::NON_VEG_INDIC) => 'non_veg',
            $is(self::EGG, self::EGG_INDIC) => 'egg',
            $is(self::VEG, self::VEG_INDIC) => 'veg',
            default => null,
        };
    }

    private function yesNo(string $key, string $said): ?bool
    {
        return match ($key) {
            'ac' => preg_match('/(?<![\p{L}])(?:non[\s-]?a\.?c|without a\.?c|no a\.?c)(?![\p{L}])/iu', $said) ? false
                : (preg_match('/(?<![\p{L}])(?:a\.?c|air[\s-]?condition(?:ed|er|ing)?)(?![\p{L}])/iu', $said) ? true : null),
            'negotiable' => preg_match('/negotiable|negotiate|can discuss|discussable|bargain/iu', $said) ? true : null,
            'delivery' => preg_match('/(?<!no |not |without )(?<![\p{L}])(?:home )?deliver(?:y|s)?(?![\p{L}])/iu', $said) ? true : null,
            default => null,
        };
    }

    /** "chicken biryani non veg rupees" → "Chicken Biryani"; drops choices said at the end ("… diesel manual"). */
    private function tidyName(string $name, array $strip): string
    {
        // A choice heard as "breakfast dinner" was said as "breakfast and dinner" or "breakfast + dinner".
        $words = array_map(fn ($p) => implode('(?:[\s+&,\/\-]|and)+', array_map(fn ($w) => preg_quote($w, '/'), explode(' ', $p))), array_filter($strip));
        $edge = self::FILLER.($words ? '|'.implode('|', $words) : '');
        do {
            $before = $name;
            $name = trim((string) preg_replace('/\s+/u', ' ', $name), " \t-:,.;§");
            $name = (string) preg_replace('/^(?:'.$edge.')(?![\p{L}\p{M}])\s*|(?<![\p{L}\p{M}])(?:'.$edge.')$/iu', '', $name);
        } while ($name !== $before);

        $name = mb_convert_case($name, MB_CASE_TITLE, 'UTF-8');

        return (string) preg_replace_callback('/(?<![\p{L}\d])('.implode('|', self::CAPITALS).')(?![\p{L}\d])/iu', fn ($m) => mb_strtoupper($m[1]), $name);
    }
}
