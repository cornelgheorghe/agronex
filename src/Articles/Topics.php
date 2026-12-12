<?php

namespace App\Articles;

/**
 * The article categories and the tags, found in the text by fixed word lists (no AI): the
 * same text always gets the same category and tags, and every tag can be checked in it.
 */
final class Topics
{
    /** key (URL) => name, short name for cards, colour, icon, description for the category page */
    public const CATEGORIES = [
        'plati-apia' => ['name' => 'Plăți & APIA', 'short' => 'APIA', 'tone' => 'forest', 'icon' => 'landmark',
            'text' => 'Plățile directe, subvențiile pe hectar și pe animal, cererea unică, IPA Online și ajutoarele plătite de APIA.'],
        'fonduri-europene' => ['name' => 'Fonduri europene', 'short' => 'Fonduri UE', 'tone' => 'sky', 'icon' => 'euro',
            'text' => 'Apeluri de proiecte, ghiduri de finanțare, AFIR, PNRR și Planul Strategic PAC 2023-2027.'],
        'zootehnie' => ['name' => 'Zootehnie', 'short' => 'Zootehnie', 'tone' => 'rose', 'icon' => 'milk',
            'text' => 'Creșterea animalelor, sănătate veterinară, lapte, carne, apicultură și sprijinul pentru crescători.'],
        'culturi' => ['name' => 'Culturi & sol', 'short' => 'Culturi', 'tone' => 'harvest', 'icon' => 'wheat',
            'text' => 'Cereale, legume, pomicultură, vie, irigații, îngrășăminte, semințe și protecția plantelor.'],
        'piata' => ['name' => 'Piață & produse', 'short' => 'Piață', 'tone' => 'amber', 'icon' => 'trending-up',
            'text' => 'Prețuri, comercializare, export, târguri și produsele românești recunoscute.'],
        'legislatie' => ['name' => 'Legislație', 'short' => 'Legislație', 'tone' => 'slate', 'icon' => 'scale',
            'text' => 'Hotărâri de guvern, ordine, legi și proiecte de acte normative pentru agricultură.'],
        'politici-agricole' => ['name' => 'Politici agricole', 'short' => 'Politici', 'tone' => 'emerald', 'icon' => 'building-2',
            'text' => 'Deciziile Ministerului Agriculturii, negocierile europene și programele naționale.'],
    ];

    /** where an article of a source goes when its words point nowhere in particular */
    private const SOURCE_DEFAULT = ['apia' => 'plati-apia', 'mipe' => 'fonduri-europene', 'madr' => 'politici-agricole'];

    /** category => regular expressions on the folded text (lower case, no diacritics) */
    private const CATEGORY_WORDS = [
        'plati-apia' => ['\bapia\b', '\bplat(a|i|ile|ilor) (directe|in avans|finale|pe suprafata)', '\bsubventi', '\bcuantum', '\bbiss\b', '\bcriss\b', 'eco-?schem',
            'ipa online', 'cerer(ea|ile|ii)? unic', 'sprijin(ul)? cuplat', 'ajutoar(e|ele) nationale tranzitorii', 'autoriz(are|area|at) (la|pentru) plata', 'adeverint'],
        'fonduri-europene' => ['\bafir\b', '\bpnrr\b', 'fondur(i|ile|ilor) europen', 'apel(ul|uri)? de proiecte', 'ghidul? solicitantului', 'nerambursabil', '\binvestiti',
            'plan(ul)? (national )?strategic', '\bps pac\b', '\bpndr\b', 'interventi(a|ei) dr-', '\bmipe\b', 'cerer(ea|i|ile) de finantare', '\bprogramul\b'],
        'zootehnie' => ['\banimal', '\bporc', '\bpesta\b', '\bbovin', '\bovin', '\bcaprin', '\bpasari', '\bavicol', '\blapte', '\bcarn(e|ii)\b', 'apicult', '\balbin', '\bmiere',
            '\bansvsa\b', 'sanitar(a|e)? veterinar', 'zootehn', 'crescator'],
        'culturi' => ['\bcultur(i|a|ile|ilor)\b', '\biriga', 'ingrasamint', '\bseminte', '\bcereal', '\bgrau', '\bporumb', 'floarea-soarelui', '\brapita', '\blegum', '\bfruct', 'pomicol',
            'viticol', 'fitosanitar', 'pesticid', '\bsecet', '\bsol(ului)?\b', '\brecolt', '\bsemanat'],
        'piata' => ['\bpret(ul|uri|urile|urilor)?\b', '\bpiat(a|ei)\b', 'comercializ', '\bexport', '\bimport', '\btarg', 'traditional', 'indicati(e|a|ei) geografic', '\bigp\b', '\bdop\b', 'produs(e|ul)? romanes', '\bconsumator',
            'lant(ul)? scurt', '\bproducator(i|ii|ilor)? (autohtoni|locali|romani)'],
        'legislatie' => ['hotarar(ea|ii) guvernului', '\bhg nr', 'ordonant', '\boug\b', '\bordin(ul|ului)? (comun )?(\w+\/)*\w* ?nr', '\blege(a|ii)? nr', 'monitorul oficial',
            'proiect(ul)? de act normativ', 'consultare publica', 'curtea de apel', 'act(ul)? normativ', '\binstant'],
        'politici-agricole' => ['\bministr', '\bmadr\b', 'agrifish', 'comisi(a|ei) europene', '\bpac\b', 'politic(a|ii) agricol', 'consiliul? (de )?ministri'],
    ];

    /** tag name => regular expression on the folded text */
    private const TAGS = [
        'APIA' => '\bapia\b', 'AFIR' => '\bafir\b', 'MADR' => '\bmadr\b|ministerul agriculturii', 'ANSVSA' => '\bansvsa\b', 'PNRR' => '\bpnrr\b',
        'PS PAC 2023-2027' => 'plan(ul)? (national )?strategic|\bps pac\b|\bpns\b', 'PNDR' => '\bpndr\b', 'BISS' => '\bbiss\b', 'CRISS' => '\bcriss\b',
        'Eco-scheme' => 'eco-?schem', 'Sprijin cuplat' => 'sprijin(ul)? cuplat', 'Ajutoare de stat' => 'ajutor(ul|ului|ului de)? de stat|schem(a|ei) de ajutor',
        'Tineri fermieri' => 'tiner(i|ii|ilor) fermier', 'Irigații' => '\biriga', 'Îngrășăminte' => 'ingrasamint', 'Motorină' => '\bmotorin|\bacciz',
        'Secetă' => '\bsecet', 'Pesta porcină africană' => 'pest(a|ei) porcin', 'Carne de porc' => 'carn(e|ii|ea) (proaspete? )?de porc|\bporcin', 'Lapte' => '\blapte|\blaptelui',
        'Porcine' => '\bporc(i|ilor|ine)\b|\bporcin', 'Ajutor de minimis' => 'minimis', 'Apicultură' => 'apicult|\balbin', 'Legume' => '\blegum', 'Fructe' => '\bfruct|pomicult', 'Viticultură' => 'viticult|vit(a|ei) de vie|\bstrugur',
        'Cereale' => '\bcereal|\bgrau\b|\bgraului\b|\bporumb', 'Floarea-soarelui' => 'floarea-soarelui', 'Asigurări agricole' => 'asigurar(i|ilor|e) agricol|\basigurat',
        'Credite' => '\bcredit(e|ul|ele|are)?\b', 'IPA Online' => 'ipa online', 'Cererea unică' => 'cerer(ea|ile|ii)? unic', 'Despăgubiri' => 'despagub',
        'Produse tradiționale' => 'traditional', 'Indicații geografice' => 'indicati(e|a|ei|i) geografic|\bigp\b|\bdop\b', 'Târguri' => '\btarg',
        'Ghidul solicitantului' => 'ghidul? solicitantului', 'Consultare publică' => 'consultare publica', 'Monitorul Oficial' => 'monitorul oficial',
        'Bovine' => '\bbovin', 'Ovine și caprine' => '\bovin|\bcaprin', 'Păsări' => '\bpasari|\bavicol', 'Pescuit și acvacultură' => '\bpescuit|acvacult',
        'Siguranța alimentelor' => 'siguranta aliment|sigurant(a|ei) alimentelor', 'Export' => '\bexport', 'Dezvoltare rurală' => '(?<!agriculturii si )dezvoltar(e|ii) rural',
        'Grupuri de producători' => 'grup(uri|urile)? de producatori', 'Cooperative agricole' => 'cooperativ', 'Agricultură ecologică' => 'agricultur(a|ii) ecologic|\bbio\b',
        'Fonduri europene' => 'fondur(i|ile|ilor) europen', 'Investiții' => '\binvestiti', 'Comisia Europeană' => 'comisi(a|ei) europene',
    ];

    private const MAX_TAGS = 6;

    /** named in almost every release: a tag only when the title is about them */
    private const TITLE_ONLY = ['APIA', 'MADR'];

    /** Lower case without diacritics, for matching. */
    public static function fold(string $text): string
    {
        return strtr(mb_strtolower($text), ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't', '„' => '"', '”' => '"']);
    }

    public static function slug(string $text, int $max = 90): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', self::fold($text)), '-');
        if (\strlen($slug) > $max) {
            $slug = substr($slug, 0, $max);
            $slug = str_contains($slug, '-') ? substr($slug, 0, (int) strrpos($slug, '-')) : $slug;
        }

        return $slug !== '' ? $slug : 'articol';
    }

    /** Letters and digits of a title, to notice the same release published by two institutions. */
    public static function titleKey(string $title): string
    {
        return substr((string) preg_replace('/[^a-z0-9]+/', '', self::fold($title)), 0, 70);
    }

    public static function category(string $title, string $text, ?string $source): string
    {
        $title = self::fold($title);
        $text = self::fold($text);
        $scores = [];
        foreach (self::CATEGORY_WORDS as $category => $patterns) {
            $score = 0;
            foreach ($patterns as $pattern) {
                $score += 3 * preg_match_all('/'.$pattern.'/u', $title) + min(3, preg_match_all('/'.$pattern.'/u', $text));
            }
            $scores[$category] = $score;
        }
        // The ministry and the agency are named in almost every release: they only decide when nothing else does.
        $scores['politici-agricole'] = intdiv($scores['politici-agricole'], 2);
        arsort($scores);
        $best = (string) array_key_first($scores);
        $default = self::SOURCE_DEFAULT[$source ?? ''] ?? 'politici-agricole';

        return $scores[$best] >= 4 && $scores[$best] > ($scores[$default] ?? 0) ? $best : $default;
    }

    /** @return list<string> tag names, the most present first */
    public static function tags(string $title, string $text): array
    {
        $title = self::fold($title);
        $text = self::fold($text);
        $scores = [];
        foreach (self::TAGS as $name => $pattern) {
            $inTitle = preg_match_all('/'.$pattern.'/u', $title);
            $inText = preg_match_all('/'.$pattern.'/u', $text);
            if ($inTitle > 0 || ($inText >= 2 && !\in_array($name, self::TITLE_ONLY, true))) {
                $scores[$name] = 5 * $inTitle + $inText;
            }
        }
        arsort($scores);

        return \array_slice(array_keys($scores), 0, self::MAX_TAGS);
    }

    /**
     * Tags typed by the editors, separated by commas.
     *
     * @return list<string>
     */
    public static function parseTags(string $typed): array
    {
        $tags = [];
        foreach (explode(',', $typed) as $tag) {
            $tag = trim((string) preg_replace('/\s+/u', ' ', ltrim(trim($tag), '#')));
            if ($tag !== '' && mb_strlen($tag) <= 60 && !isset($tags[self::slug($tag)])) {
                $tags[self::slug($tag)] = $tag;
            }
        }

        return \array_slice(array_values($tags), 0, 12);
    }
}
