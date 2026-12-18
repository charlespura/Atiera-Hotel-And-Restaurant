<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines (Filipino)
    |--------------------------------------------------------------------------
    |
    | Same keys as lang/en/validation.php. ":attribute" is the field's name
    | (for example "email"), so each line reads "Ang :attribute ...".
    |
    */

    'accepted' => 'Kailangang tanggapin ang :attribute.',
    'accepted_if' => 'Kailangang tanggapin ang :attribute kapag ang :other ay :value.',
    'active_url' => 'Kailangang valid na URL ang :attribute.',
    'after' => 'Kailangang petsa pagkatapos ng :date ang :attribute.',
    'after_or_equal' => 'Kailangang petsa sa o pagkatapos ng :date ang :attribute.',
    'alpha' => 'Mga titik lang ang puwede sa :attribute.',
    'alpha_dash' => 'Mga titik, numero, gitling at underscore lang ang puwede sa :attribute.',
    'alpha_num' => 'Mga titik at numero lang ang puwede sa :attribute.',
    'any_of' => 'Hindi valid ang :attribute.',
    'array' => 'Kailangang listahan (array) ang :attribute.',
    'array_keys' => 'Ang mga key lang na ito ang puwede sa :attribute: :values.',
    'ascii' => 'Mga simpleng titik, numero at simbolo lang ang puwede sa :attribute.',
    'base64' => 'Kailangang valid na Base64 string ang :attribute.',
    'before' => 'Kailangang petsa bago ang :date ang :attribute.',
    'before_or_equal' => 'Kailangang petsa sa o bago ang :date ang :attribute.',
    'between' => [
        'array' => 'Kailangang may :min hanggang :max na item ang :attribute.',
        'file' => 'Kailangang :min hanggang :max kilobytes ang :attribute.',
        'numeric' => 'Kailangang nasa pagitan ng :min at :max ang :attribute.',
        'string' => 'Kailangang :min hanggang :max na character ang :attribute.',
    ],
    'boolean' => 'Kailangang true o false ang :attribute.',
    'can' => 'May hindi pinapayagang value ang :attribute.',
    'confirmed' => 'Hindi tugma ang kumpirmasyon ng :attribute.',
    'contains' => 'Kulang ng kailangang value ang :attribute.',
    'current_password' => 'Mali ang password.',
    'date' => 'Kailangang valid na petsa ang :attribute.',
    'date_equals' => 'Kailangang petsang :date ang :attribute.',
    'date_format' => 'Kailangang sumunod sa format na :format ang :attribute.',
    'decimal' => 'Kailangang may :decimal decimal place ang :attribute.',
    'declined' => 'Kailangang tanggihan ang :attribute.',
    'declined_if' => 'Kailangang tanggihan ang :attribute kapag ang :other ay :value.',
    'different' => 'Kailangang magkaiba ang :attribute at :other.',
    'digits' => 'Kailangang :digits na digit ang :attribute.',
    'digits_between' => 'Kailangang :min hanggang :max na digit ang :attribute.',
    'dimensions' => 'Hindi tama ang laki ng larawan sa :attribute.',
    'distinct' => 'May dobleng value ang :attribute.',
    'doesnt_contain' => 'Hindi puwedeng maglaman ang :attribute ng alinman sa mga ito: :values.',
    'doesnt_end_with' => 'Hindi puwedeng magtapos ang :attribute sa alinman sa mga ito: :values.',
    'doesnt_start_with' => 'Hindi puwedeng magsimula ang :attribute sa alinman sa mga ito: :values.',
    'email' => 'Kailangang valid na email address ang :attribute.',
    'encoding' => 'Kailangang naka-encode sa :encoding ang :attribute.',
    'ends_with' => 'Kailangang magtapos ang :attribute sa isa sa mga ito: :values.',
    'enum' => 'Hindi valid ang napiling :attribute.',
    'exists' => 'Hindi valid ang napiling :attribute.',
    'extensions' => 'Kailangang may isa sa mga extension na ito ang :attribute: :values.',
    'file' => 'Kailangang file ang :attribute.',
    'filled' => 'Kailangang may laman ang :attribute.',
    'gt' => [
        'array' => 'Kailangang may higit sa :value na item ang :attribute.',
        'file' => 'Kailangang higit sa :value kilobytes ang :attribute.',
        'numeric' => 'Kailangang higit sa :value ang :attribute.',
        'string' => 'Kailangang higit sa :value na character ang :attribute.',
    ],
    'gte' => [
        'array' => 'Kailangang may :value na item o higit pa ang :attribute.',
        'file' => 'Kailangang :value kilobytes o higit pa ang :attribute.',
        'numeric' => 'Kailangang :value o higit pa ang :attribute.',
        'string' => 'Kailangang :value na character o higit pa ang :attribute.',
    ],
    'hex_color' => 'Kailangang valid na hexadecimal na kulay ang :attribute.',
    'image' => 'Kailangang larawan ang :attribute.',
    'in' => 'Hindi valid ang napiling :attribute.',
    'in_array' => 'Kailangang nasa :other ang :attribute.',
    'in_array_keys' => 'Kailangang may kahit isa sa mga key na ito ang :attribute: :values.',
    'integer' => 'Kailangang buong numero ang :attribute.',
    'ip' => 'Kailangang valid na IP address ang :attribute.',
    'ipv4' => 'Kailangang valid na IPv4 address ang :attribute.',
    'ipv6' => 'Kailangang valid na IPv6 address ang :attribute.',
    'json' => 'Kailangang valid na JSON string ang :attribute.',
    'list' => 'Kailangang listahan ang :attribute.',
    'lowercase' => 'Kailangang maliliit na titik ang :attribute.',
    'lt' => [
        'array' => 'Kailangang may kulang sa :value na item ang :attribute.',
        'file' => 'Kailangang kulang sa :value kilobytes ang :attribute.',
        'numeric' => 'Kailangang kulang sa :value ang :attribute.',
        'string' => 'Kailangang kulang sa :value na character ang :attribute.',
    ],
    'lte' => [
        'array' => 'Hindi puwedeng lumampas sa :value na item ang :attribute.',
        'file' => 'Kailangang :value kilobytes o mas kaunti ang :attribute.',
        'numeric' => 'Kailangang :value o mas mababa ang :attribute.',
        'string' => 'Kailangang :value na character o mas kaunti ang :attribute.',
    ],
    'mac_address' => 'Kailangang valid na MAC address ang :attribute.',
    'max' => [
        'array' => 'Hindi puwedeng lumampas sa :max na item ang :attribute.',
        'file' => 'Hindi puwedeng lumampas sa :max kilobytes ang :attribute.',
        'numeric' => 'Hindi puwedeng lumampas sa :max ang :attribute.',
        'string' => 'Hindi puwedeng lumampas sa :max na character ang :attribute.',
    ],
    'max_digits' => 'Hindi puwedeng lumampas sa :max na digit ang :attribute.',
    'mimes' => 'Kailangang file na :values ang :attribute.',
    'mimetypes' => 'Kailangang file na :values ang :attribute.',
    'min' => [
        'array' => 'Kailangang may kahit :min na item ang :attribute.',
        'file' => 'Kailangang kahit :min kilobytes ang :attribute.',
        'numeric' => 'Kailangang kahit :min ang :attribute.',
        'string' => 'Kailangang kahit :min na character ang :attribute.',
    ],
    'min_digits' => 'Kailangang may kahit :min na digit ang :attribute.',
    'missing' => 'Dapat walang :attribute.',
    'missing_if' => 'Dapat walang :attribute kapag ang :other ay :value.',
    'missing_unless' => 'Dapat walang :attribute maliban kung ang :other ay :value.',
    'missing_with' => 'Dapat walang :attribute kapag may :values.',
    'missing_with_all' => 'Dapat walang :attribute kapag may :values.',
    'multiple_of' => 'Kailangang multiple ng :value ang :attribute.',
    'not_in' => 'Hindi valid ang napiling :attribute.',
    'not_regex' => 'Hindi tama ang format ng :attribute.',
    'numeric' => 'Kailangang numero ang :attribute.',
    'password' => [
        'letters' => 'Kailangang may kahit isang titik ang :attribute.',
        'mixed' => 'Kailangang may kahit isang malaki at isang maliit na titik ang :attribute.',
        'numbers' => 'Kailangang may kahit isang numero ang :attribute.',
        'symbols' => 'Kailangang may kahit isang simbolo ang :attribute.',
        'uncompromised' => 'Lumabas na sa isang data leak ang :attribute na ito. Pumili ng ibang :attribute.',
    ],
    'present' => 'Kailangang naroon ang :attribute.',
    'present_if' => 'Kailangang naroon ang :attribute kapag ang :other ay :value.',
    'present_unless' => 'Kailangang naroon ang :attribute maliban kung ang :other ay :value.',
    'present_with' => 'Kailangang naroon ang :attribute kapag may :values.',
    'present_with_all' => 'Kailangang naroon ang :attribute kapag may :values.',
    'prohibited' => 'Hindi pinapayagan ang :attribute.',
    'prohibited_if' => 'Hindi pinapayagan ang :attribute kapag ang :other ay :value.',
    'prohibited_if_accepted' => 'Hindi pinapayagan ang :attribute kapag tinanggap ang :other.',
    'prohibited_if_declined' => 'Hindi pinapayagan ang :attribute kapag tinanggihan ang :other.',
    'prohibited_unless' => 'Hindi pinapayagan ang :attribute maliban kung ang :other ay nasa :values.',
    'prohibits' => 'Kapag may :attribute, hindi puwedeng may :other.',
    'regex' => 'Hindi tama ang format ng :attribute.',
    'required' => 'Kailangan ang :attribute.',
    'required_array_keys' => 'Kailangang may laman ang :attribute para sa: :values.',
    'required_if' => 'Kailangan ang :attribute kapag ang :other ay :value.',
    'required_if_accepted' => 'Kailangan ang :attribute kapag tinanggap ang :other.',
    'required_if_declined' => 'Kailangan ang :attribute kapag tinanggihan ang :other.',
    'required_unless' => 'Kailangan ang :attribute maliban kung ang :other ay nasa :values.',
    'required_with' => 'Kailangan ang :attribute kapag may :values.',
    'required_with_all' => 'Kailangan ang :attribute kapag may :values.',
    'required_without' => 'Kailangan ang :attribute kapag walang :values.',
    'required_without_all' => 'Kailangan ang :attribute kapag wala ang lahat ng :values.',
    'same' => 'Kailangang tugma ang :attribute at :other.',
    'size' => [
        'array' => 'Kailangang may :size na item ang :attribute.',
        'file' => 'Kailangang :size kilobytes ang :attribute.',
        'numeric' => 'Kailangang :size ang :attribute.',
        'string' => 'Kailangang :size na character ang :attribute.',
    ],
    'starts_with' => 'Kailangang magsimula ang :attribute sa isa sa mga ito: :values.',
    'string' => 'Kailangang text ang :attribute.',
    'timezone' => 'Kailangang valid na time zone ang :attribute.',
    'unique' => 'May gumagamit na ng :attribute na ito.',
    'uploaded' => 'Hindi na-upload ang :attribute.',
    'uppercase' => 'Kailangang malalaking titik ang :attribute.',
    'url' => 'Kailangang valid na URL ang :attribute.',
    'ulid' => 'Kailangang valid na ULID ang :attribute.',
    'uuid' => 'Kailangang valid na UUID ang :attribute.',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'custom-message',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | Field names that show inside the messages above. Form Requests that pass
    | their own attributes() wrap each name in __() instead.
    |
    */

    'attributes' => [],

];
