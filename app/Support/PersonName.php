<?php

namespace App\Support;

use Illuminate\Support\Str;

class PersonName
{
    /**
     * Partículas que van pegadas a la palabra siguiente ("Del Castillo",
     * "De Los Angeles"), para tratarlas como un solo apellido o nombre.
     */
    private const PARTICLES = ['de', 'del', 'la', 'las', 'los', 'y'];

    /**
     * Nombres de pila, en minúscula y sin tildes. Sale de una lista de nombres
     * comunes en Colombia más los de los pacientes de H&L revisados a mano en
     * diciembre de 2026. Quedan fuera los que también son apellidos frecuentes
     * (Alba, Angel, Reina, Miranda...).
     */
    private const GIVEN_NAMES = [
        'abdul', 'abigail', 'adela', 'adelaida', 'adiela', 'adriana', 'adriano', 'agustin', 'aida', 'ailet',
        'alana', 'alberto', 'alcira', 'aleida', 'alejandra', 'alejandro', 'alexa', 'alexander', 'alexandra',
        'alexis', 'alfonso', 'alfredo', 'aliarcid', 'alicia', 'alis', 'alix', 'alma', 'alvaro', 'alycia', 'amalia',
        'amanda', 'amelia', 'amparo', 'ana', 'ana-maria', 'anabel', 'anders', 'anderson', 'andrea', 'andres',
        'angela', 'angelica', 'angelo', 'angie', 'annabella', 'antonia', 'antonio', 'anuar', 'april', 'argemira',
        'ariana', 'ariel', 'arlys', 'arthur', 'arturo', 'ashley', 'astrid', 'august', 'augusto', 'aura', 'ayda',
        'aydee', 'azucena', 'barbara', 'beatriz', 'belsy', 'benjamin', 'berta', 'bertha', 'betty', 'bibiana',
        'bismaida', 'blanca', 'brenda', 'brigitte', 'bryan', 'camila', 'camilo', 'candelaria', 'carla', 'carlos',
        'carlota', 'carmen', 'carmenza', 'carol', 'carolay', 'carolina', 'caroline', 'carolyn', 'catalina',
        'catherine', 'cecilia', 'celia', 'celmira', 'cesar', 'charlie', 'christina', 'cindy', 'cinthya', 'cintya',
        'clara', 'claudia', 'clemencia', 'constanza', 'consuelo', 'cori', 'cristian', 'cristina', 'cristobal',
        'dalia', 'dalila', 'daniel', 'daniela', 'daniella', 'darling', 'dary', 'david', 'dayana', 'dayra', 'deisy',
        'delia', 'denis', 'denisse', 'deyanira', 'diana', 'diane', 'diego', 'dilia', 'dolly', 'dolores', 'dora',
        'dorian', 'doris', 'eddy', 'edgar', 'edhit', 'edilberto', 'edilma', 'edison', 'edith', 'edna', 'eduardo',
        'edwin', 'elduara', 'elektra', 'elena', 'elia', 'eliana', 'elisa', 'elizabeth', 'elkin', 'elsa', 'elsy',
        'elva', 'elvira', 'emilce', 'emildre', 'emilia', 'emiro', 'emma', 'emperatriz', 'eneida', 'enith',
        'enrique', 'erica', 'ericka', 'erika', 'ernesto', 'esmeralda', 'esperanza', 'esteban', 'estefania',
        'estela', 'estella', 'ester', 'esther', 'eugenia', 'eugenio', 'eulalia', 'eva', 'evelin', 'evelyn',
        'fabian', 'fabiana', 'fabio', 'fabiola', 'fanny', 'fatima', 'fayber', 'federico', 'felipe', 'felisa',
        'fernanda', 'fernando', 'fidel', 'fiona', 'flor', 'francia', 'francine', 'francisco', 'francy', 'freddy',
        'fredy', 'gabriel', 'gabriela', 'gema', 'george', 'georgina', 'geraldin', 'geraldine', 'gerardo', 'german',
        'gessica', 'giancarlo', 'gilberto', 'gilma', 'gina', 'giorgina', 'giovanna', 'gisela', 'gisell', 'giselle',
        'gissel', 'gissela', 'gisselle', 'gladis', 'gladys', 'gloria', 'gonzalo', 'graciela', 'greis', 'guillermo',
        'gustavo', 'harold', 'hector', 'heidy', 'helen', 'helena', 'henry', 'hermes', 'herminia', 'hernan',
        'hernando', 'heysi', 'hilda', 'hugo', 'humberto', 'ibet', 'ilse', 'imer', 'ines', 'ingrid', 'irene', 'iris',
        'isaac', 'isabel', 'isabela', 'isabella', 'isadora', 'ishanique', 'ivan', 'iviquemberly', 'ivonne',
        'jacquelin', 'jacqueline', 'jael', 'jagel', 'jahdiel', 'jaime', 'jairo', 'janeth', 'jaqueline', 'jasleidy',
        'javier', 'jazmin', 'jeanette', 'jeanneth', 'jefersson', 'jeimmy', 'jeimy', 'jeinny', 'jennifer', 'jenny',
        'jeny', 'jessica', 'jesus', 'jhoana', 'jhon', 'jhonny', 'jimena', 'joanna', 'joaquin', 'johana', 'johanna',
        'johanne', 'john', 'jorge', 'jose', 'josefina', 'joselin', 'josias', 'juan', 'juana', 'juanita', 'juddy',
        'judilith', 'judith', 'judy', 'julia', 'julian', 'juliana', 'julieta', 'julieth', 'julio', 'july', 'karen',
        'karime', 'karin', 'karina', 'karol', 'kassen', 'katerin', 'katerine', 'katherin', 'katherine', 'kathleen',
        'kathy', 'kelly', 'kenneth', 'kerry', 'keynis', 'lady', 'laura', 'laureano', 'leidi', 'leidy', 'leona',
        'leonardo', 'leonor', 'leslie', 'lesly', 'leticia', 'libardo', 'libia', 'licia', 'lida', 'ligia', 'lila',
        'lilia', 'liliam', 'lilian', 'liliana', 'lilibeth', 'lina', 'linda', 'liseth', 'lisseth', 'lizbeth',
        'lizet', 'lizeth', 'loredana', 'lorelle', 'lorena', 'lorenza', 'lourdes', 'lucelly', 'lucero', 'lucia',
        'luciana', 'luciano', 'lucila', 'lucrecia', 'lucy', 'luis', 'luisa', 'luz', 'luz-marina', 'luzdary',
        'luzelly', 'luzmila', 'mabel', 'magaly', 'magda', 'magdalena', 'maira', 'manuel', 'manuela', 'marcel',
        'marcela', 'marcia', 'marco', 'margarita', 'margoth', 'maria', 'mariana', 'maribel', 'mariela', 'marilu',
        'marina', 'mario', 'marisela', 'marisol', 'maritza', 'mariuza', 'mariyen', 'marlen', 'marlene', 'marleny',
        'marlon', 'marly', 'marta', 'martha', 'martin', 'mary', 'marylin', 'maryluz', 'maryory', 'maryuri', 'mateo',
        'matilde', 'maura', 'mauricio', 'mauro', 'maximiliano', 'mayer', 'mayerly', 'mayra', 'mayury', 'melisa',
        'melissa', 'mercedes', 'mercy', 'mery', 'michelle', 'miguel', 'milady', 'mildred', 'milena', 'mirele',
        'mireya', 'miriam', 'miryam', 'miryan', 'misael', 'monica', 'mourad', 'myriam', 'nancy', 'natalia',
        'nataly', 'nathalia', 'nathalie', 'nayibe', 'neify', 'nelly', 'nelson', 'nestor', 'neyla', 'nicol',
        'nicolas', 'nidia', 'nidya', 'nirvana', 'nohora', 'nora', 'norma', 'nubia', 'nury', 'odilia', 'ofelia',
        'olga', 'olivia', 'omaira', 'omar', 'orlando', 'oscar', 'osiris', 'otilia', 'pablo', 'paloma', 'pamela',
        'paola', 'patricia', 'paul', 'paula', 'paulina', 'pedro', 'piedad', 'pilar', 'plinio', 'priscila', 'rachel',
        'rafael', 'ramiro', 'ramon', 'randy', 'raquel', 'raul', 'regina', 'reinaldo', 'renata', 'rene', 'ricardo',
        'rigoberto', 'roberto', 'rocio', 'rodrigo', 'rolando', 'rosa', 'rosalba', 'rosaly', 'rosana', 'rosario',
        'rossana', 'rossy', 'rubby', 'ruben', 'rubiela', 'ruby', 'ruth', 'sabina', 'saira', 'sajamaya', 'salome',
        'salvatore', 'samanta', 'samuel', 'sandra', 'sandy', 'santiago', 'sara', 'sebastian', 'sergio', 'shawny',
        'shayne', 'shirley', 'shuai', 'silvia', 'simon', 'slendy', 'sofia', 'sol', 'soledad', 'sonia', 'soraya',
        'stefani', 'stefania', 'stella', 'stephanie', 'stephany', 'stiven', 'suha', 'sulma', 'susana', 'suzanne',
        'svetlana', 'tania', 'tatiana', 'teresa', 'tilcia', 'tomas', 'trancito', 'uriel', 'ursula', 'valentina',
        'valeria', 'valerie', 'vanessa', 'veronica', 'vicente', 'victor', 'victoria', 'violeta', 'virginia',
        'vivian', 'viviana', 'vladimir', 'wendy', 'william', 'wilson', 'xiaolei', 'ximena', 'xiomara', 'yadira',
        'yamid', 'yamile', 'yamyly', 'yana', 'yanet', 'yaneth', 'yaqueline', 'yasmin', 'yasmith', 'yazmin', 'yeimi',
        'yeimy', 'yenifer', 'yennifer', 'yenny', 'yesenia', 'yesica', 'yesid', 'yessica', 'ymma', 'yohana',
        'yolanda', 'yolima', 'yomara', 'yudardy', 'yudy', 'yuli', 'yulia', 'yuliana', 'yulieth', 'yuly', 'yuranni',
        'yurany', 'yuri', 'yurika', 'yvonne', 'zaide', 'zaidt', 'zoila', 'zoraida', 'zulay', 'zuleima', 'zully',
        'zulma',
    ];

    /**
     * Las bases de H&L traen el nombre en un solo campo y en orden variable
     * ("REYES SANDRA" / "MARIA CLAUDIA RUIZ DURAN"). Se busca en qué extremo
     * están los nombres de pila conocidos y se toman de ese lado, como mínimo
     * la mitad de las palabras (el segundo nombre suele no estar en la lista).
     * Si no hay ninguno, o aparecen a la misma distancia de ambos extremos, se
     * parte por la mitad. Nombre + apellido siempre contiene todas las palabras.
     *
     * @return array{0: string, 1: string} [nombres, apellidos]
     */
    public static function split(string $name): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        $words = explode(' ', mb_convert_case(mb_strtolower($name), MB_CASE_TITLE, 'UTF-8'));

        if (count($words) === 1) {
            return [$words[0], '-'];
        }

        $units = self::groupParticles($words);
        $count = count($units);
        $half = intdiv($count, 2);

        $givenPositions = array_keys(array_filter($units, fn (string $unit): bool => self::isGivenName($unit)));

        if ($givenPositions === []) {
            return self::splitAt($units, $half);
        }

        $distanceFromStart = $givenPositions[0];
        $distanceFromEnd = $count - 1 - end($givenPositions);

        if ($distanceFromStart < $distanceFromEnd) {
            $end = max(array_filter($givenPositions, fn (int $position): bool => $position < $count - 1)) + 1;

            return self::splitAt($units, max($end, $half));
        }

        if ($distanceFromEnd < $distanceFromStart) {
            $start = min(array_filter($givenPositions, fn (int $position): bool => $position > 0));
            $start = min($start, $count - $half);
            [$surnames, $givenNames] = self::splitAt($units, $start);

            return [$givenNames, $surnames];
        }

        return self::splitAt($units, $half);
    }

    /**
     * @param  list<string>  $words
     * @return list<string>
     */
    private static function groupParticles(array $words): array
    {
        $units = [];
        $pending = '';

        foreach ($words as $word) {
            if (in_array(mb_strtolower($word), self::PARTICLES, true)) {
                $pending .= $word.' ';

                continue;
            }

            $units[] = $pending.$word;
            $pending = '';
        }

        if ($pending !== '') {
            $units[] = rtrim($pending);
        }

        return $units;
    }

    private static function isGivenName(string $unit): bool
    {
        $words = explode(' ', $unit);
        $word = strtolower(Str::ascii(end($words)));

        return in_array($word, self::GIVEN_NAMES, true);
    }

    /**
     * @param  list<string>  $units
     * @return array{0: string, 1: string}
     */
    private static function splitAt(array $units, int $position): array
    {
        return [implode(' ', array_slice($units, 0, $position)), implode(' ', array_slice($units, $position))];
    }
}
