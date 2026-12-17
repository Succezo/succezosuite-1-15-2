<?php
declare(strict_types=1);

/** Public identity always follows the content owner, never the visitor's session. */
final class Branding {
    public static string $owner = 'global';
    public static function useOwner(?string $owner): void { self::$owner = $owner ?: 'global'; }
    public static function value(string $key, string $fallback = ''): string {
        return function_exists('get_setting') ? (string)get_setting($key, $fallback, self::$owner) : $fallback;
    }
    public static function name(): string { return self::value('site_name', APP_NAME); }
    public static function image(string $key): string {
        $id = self::value($key);
        if (!preg_match('/^[a-f0-9]{64}$/D', $id)) return '';
        $q = Database::getConnection()->prepare("SELECT url FROM media WHERE id=? AND admin_id=? AND folder='public' AND mime_type LIKE 'image/%'");
        $q->execute([$id,self::$owner]);
        return (string)($q->fetchColumn() ?: '');
    }
    public static function logo(): string {
        $url = self::image('brand_logo');
        return $url ? '<img class="business-logo" src="'.htmlspecialchars($url,ENT_QUOTES).'" alt="" width="40" height="40">' : '';
    }
    /** Sanitised business CSS. Tags, scripts, imports and expressions are
     * stripped; anything suspicious blanks the whole block instead of
     * partially cleaning it, so a bad value can never smuggle code in. */
    public static function customCss(): string {
        $raw = self::value('brand_custom_css','');
        if (trim($raw) === '') return '';
        $css = (string)preg_replace('/<[^>]*>/', '', $raw);
        if (preg_match('/expression\s*\(|javascript\s*:|@import|behaviour\s*:/i', $css)) return '';
        return trim(substr($css, 0, 4000));
    }
    public static function head(): string {
        $color = self::value('theme_color','#1E4FD8');
        if (!preg_match('/^#[a-f0-9]{6}$/iD',$color)) $color='#1E4FD8';
        $secondary = self::value('brand_secondary',$color);
        if (!preg_match('/^#[a-f0-9]{6}$/iD',$secondary)) $secondary=$color;
        $accent = self::value('brand_accent','#C9A86A');
        if (!preg_match('/^#[a-f0-9]{6}$/iD',$accent)) $accent='#C9A86A';
        $foreground=Seo::foreground($color);
        $html='<style id="business-brand">:root{--business-color:'.$color.';--business-color-2:'.$secondary.';--business-accent:'.$accent.';--business-ink:'.$foreground.'}.business-logo{width:40px;height:40px;object-fit:contain;flex-shrink:0}.business-wordmark{display:inline-flex;align-items:center;gap:10px}.bg-brand-600,.bookme-admin .bg-brand-600,.bookme-admin .bg-blue-600{background:var(--business-color)!important;color:var(--business-ink)!important}</style>';
        $custom = self::customCss();
        if ($custom !== '') $html .= '<style id="business-custom">' . $custom . '</style>';
        $favicon=self::image('brand_favicon');
        if ($favicon) $html.='<link rel="icon" href="'.htmlspecialchars($favicon,ENT_QUOTES).'">';
        return $html;
    }
    public static function validate(array $input): array {
        $rules=['site_name'=>120,'brand_tagline'=>180,'shop_heading'=>120,'shop_description'=>500,'seo_title'=>120,'seo_description'=>320,'brand_footer'=>240];
        foreach (['brand_secondary','brand_accent'] as $ck) if (isset($input[$ck]) && $input[$ck] !== '' && !preg_match('/^#[a-f0-9]{6}$/iD', (string)$input[$ck])) throw new InvalidArgumentException('Brand colors must be six-digit hex colors.');
        if (isset($input['brand_custom_css']) && (!is_string($input['brand_custom_css']) || mb_strlen($input['brand_custom_css']) > 4000)) throw new InvalidArgumentException('Custom CSS is too long (max 4000 characters).');
        foreach (['brand_secondary','brand_accent'] as $ck) if (isset($input[$ck])) $values[$ck]=trim((string)$input[$ck]);
        if (isset($input['brand_custom_css'])) $values['brand_custom_css']=trim((string)$input['brand_custom_css']);
        $values=[];
        foreach ($rules as $key=>$limit) if (isset($input[$key])) {
            if (!is_string($input[$key]) || mb_strlen(trim($input[$key]))>$limit) throw new InvalidArgumentException('Invalid value or excessive length for '.$key);
            $values[$key]=trim($input[$key]);
        }
        if (isset($values['site_name']) && $values['site_name']==='') throw new InvalidArgumentException('Business name is required.');
        if (isset($input['seo_noindex'])) {
            if (!in_array($input['seo_noindex'],['0','1'],true)) throw new InvalidArgumentException('Invalid search visibility.');
            $values['seo_noindex']=$input['seo_noindex'];
        }
        return $values;
    }
}
