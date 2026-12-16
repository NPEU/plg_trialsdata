<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  CSVUploads.TrialsData
 *
 * @copyright   Copyright (C) NPEU 2024.
 * @license     MIT License; see LICENSE.md
 */

namespace NPEU\Plugin\CSVUploads\TrialsData\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;


/*
    Note the Trials Data system is due to change. I want it to be a Joomla component and be managed
    that way instead of by the CSV file.
    The database table is ready for that use but there's no interface for it yet so we still need to
    update the data via CSV upload.
    BUT - CSV uploading from the trials spreadsheet is problematic as it doesn't retain an immutable
    ID. I could just overwrite the table each time BUT - I don't know how long it will be before I
    have the interface ready, and I want to be abel to start using the table for other things as soon
    as necesary. This means I need to retain the ID's - I can't have them updating or ID's may not
    correspond to the correct trial.
    For now, I think I need to use the ALIAS as the identifier...

*/


/**
 * Save data to Trials database when the CSV is uploaded.
 */
class TrialsData extends CMSPlugin implements SubscriberInterface
{
    protected $autoloadLanguage = true;

    protected $t_db;

    /**
     * An internal flag whether plugin should listen any event.
     *
     * @var bool
     *
     * @since   4.3.0
     */
    protected static $enabled = false;

    /**
     * Constructor
     *
     */
    public function __construct($subject, array $config = [], bool $enabled = true)
    {
        // The above enabled parameter was taken from the Guided Tour plugin but it always seems
        // to be false so I'm not sure where this param is passed from. Overriding it for now.
        $enabled = true;


        #$this->loadLanguage();
        $this->autoloadLanguage = $enabled;
        self::$enabled          = $enabled;

        parent::__construct($subject, $config);

        // The following file is excluded from the public git repository (.gitignore) to prevent
        // accidental exposure of database credentials. However, you will need to create that file
        // in the same directory as this file, and it should contain the follow credentials:
        // $database = '[A]';
        // $hostname = '[B]';
        // $username = '[C]';
        // $password = '[D]';
        //
        // if you prefer to store these elsewhere, then the database_credentials.php can instead
        // require another file or indeed any other mechanism of retrieving the credentials, just so
        // long as those four variables are assigned.
        require_once(realpath(dirname(dirname(__DIR__))) . '/database_credentials.php');

        try {
            $this->t_db = new \PDO("mysql:host=$hostname;dbname=$database", $username, $password, [
                \PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8;'
            ]);
        }
        catch(\PDOException $e) {
            echo $e->getMessage();
            exit;
        }
    }

    /**
     * function for getSubscribedEvents : new Joomla 4 feature
     *
     * @return array
     *
     * @since   4.3.0
     */
    public static function getSubscribedEvents(): array
    {
        return self::$enabled ? [
            'onAfterLoadCSV' => 'onAfterLoadCSV',
        ] : [];
    }

    /**
     * @param   array  $csv  Array holding data
     *
     * @return  string 'STOP'
     */
    public function onAfterLoadCSV(Event $event): string
    {
        [$csv, $filename] = array_values($event->getArguments());

        if ($filename != 'trials-data.csv') {
            return false;
        }

        $table = 'jancore_trials';

        $sql = 'SELECT id, alias FROM jancore_trials';
        $stmt = $this->t_db->prepare($sql);
        $stmt->execute();

        $alias_id_map  = [];
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        foreach($rows as $row) {
            if (!empty($row['alias'])) {
                $alias_id_map[$row['alias']] = $row['id'];
            }
        }
        #echo '<pre>'; var_dump($alias_id_map); echo '</pre>'; exit;

        #// Remove first row as it's heading names:
        #array_shift( $csv );
        #$sql = ['TRUNCATE `' . $table .'`;'];
        $sql = [];
        foreach ($csv as  $row) {
            #echo '<pre>'; var_dump($row); echo '</pre>'; #exit;
            $rec_end   = $this->clean_year($row['Rec. end']);
            $grant_end = $this->clean_year($row['Grant end']);
            $any_end   = 'Null';
            if (is_numeric($rec_end) && is_numeric($grant_end)) {
                $any_end = max((int) $rec_end, (int) $grant_end);
            } else {
                if ($rec_end == 'Null') {
                    $any_end = $grant_end;
                } else {
                    $any_end = $rec_end;
                }
            }

            $title = $this->clean($row['Title']);
            #echo 'W<pre>'; var_dump($row['Web alias']); echo '</pre>';
            $alias_qt = !empty(trim($row['Web alias'], "'")) ? stripslashes($this->clean($row['Web alias'])) : stripslashes($this->html_id($title));
            #echo 'aq<pre>'; var_dump($alias_qt); echo '</pre>'; #exit;
            $alias = trim($alias_qt, "'");

            $web_landing_include = $this->clean_yn($row['Landing include'], 'Y');
            $web_home = ($web_landing_include == "'Y'" && !empty($alias)) ? $alias_qt : "''";

            $data = [
                'title'               => $title,
                'alias'               => $alias_qt,
                'long_title'          => $this->clean($row['Long Title']),
                'descriptor'          => $this->clean($row['Descriptor']),
                'status'              => $this->html_id(preg_replace('/\d/', '', $row['Status'])),
                'status_full'         => $this->clean($row['Status']),
                'supported_trial'     => $this->clean_yn($row['Supported Trial'], 'N'),
                'support_role'        => $this->clean($row['Support Role']),
                'follow-up-only'      => $this->clean_yn($row['Follow-up only'], 'N'),
                'multi-single'        => $this->clean($row['Multi/single']),
                'funder'              => $this->clean($row['Funder']),
                'obstetric-neonatal'  => $this->clean($row['Obstetric / Neonatal']),
                'any_start'           => $this->clean_year($row['Any start']),
                'rec_start'           => $this->clean_year($row['Rec. start']),
                'rec_start_note'      => $this->clean($row['Rec. start note']),
                'rec_end'             => $rec_end,
                'rec_end_note'        => $this->clean($row['Rec. end note']),
                'rec_target'          => $this->clean($row['Rec. target']),
                'rec_total'           => $this->clean_int($row['Rec. total']),
                'rec_note'            => $this->clean($row['Rec. note']),
                'grant_start'         => $this->clean_year($row['GRANT START DATE']),
                'grant_start_note'    => $this->clean($row['Grant start note']),
                'grant_end'           => $grant_end,
                'grant_end_note'      => $this->clean($row['Grant end note']),
                'any_end'             => $any_end,
                'protocol_year'       => $this->clean_year($row['Protocol year']),
                'protocol_year_note'  => $this->clean($row['Protocol year note']),
                'summary'             => $this->clean($row['Summary']),
                'summary_of_results'  => $this->clean($row['Summary of Results']),
                'publications'        => $this->clean($row['Publications']),
                'published_protocol'  => $this->clean($row['Published protocol']),
                'initial_source'      => $this->clean($row['Initial source']),
                'other_files'         => $this->clean($row['Other files']),
                'web_include'         => $this->clean_yn($row['Web include'], 'Y'),
                'web_landing_include' => $this->clean_yn($row['Landing include'], 'Y'),
                'web_home'            => $web_home,
                'eudract'             => $this->clean($row['EudraCT No.']),
                'rec_ref'             => $this->clean($row['REC Reference']),
                'isrctn'              => $this->clean($row['ISRCTN']),
                'ctu'                 => $this->clean($row['Clinical Trials Unit']),
                'sponsor'             => $this->clean($row['Sponsor']),
                'controller'          => $this->clean($row['Data Controller']),
                'duration'            => $this->clean($row['Duration of study']),
                'logo_alt'            => $this->clean($row['Logo alt text'])
            ];

            #echo '<pre>'; var_dump($data); echo '</pre>'; #exit;
            #echo '<pre>'; var_dump(array_key_exists($alias, $alias_id_map)); echo '</pre>'; #exit;
            if (array_key_exists($alias, $alias_id_map)) {
                // Update
                $id = $alias_id_map[$alias];
                #unset($data['id']);

                array_walk($data, function(&$value, $key){
                    $value = '`' . $key . "`=" . $value;
                });
                $sql[] = 'UPDATE `jancore_trials` SET ' . implode(',', $data) . ' WHERE id = ' . $id . ";";
            } else {
                //Insert
                #$sql[] = 'INSERT INTO `trials_data` (`' . implode('`,`', array_keys($data)). '`) VALUES (' . implode(",", $data) . ');';
                $sql[] = 'INSERT INTO `jancore_trials` (`' . implode('`,`', array_keys($data)). '`) VALUES (' . implode(",", $data) . ');';
            }

            #$sql[] = 'INSERT INTO `' . $table .'` (`' . implode('`,`', array_keys($data)). '`) VALUES (' . implode(",", $data) . ');';
        }

        $sql = implode("\n", $sql);

        // Take Nulls out of quotes:
        $sql  = str_replace("'Null'", "Null", $sql);

        #echo '<pre>'; var_dump($sql); echo '</pre>';
        #exit;

        try {
            $this->t_db->query($sql);
        }
        catch(\PDOException $e) {
            echo $e->getMessage();
            exit;
        }
        #echo '<pre>'; var_dump() $this->t_db); echo '</pre>'; exit;
        return 'STOP';
    }

    /**
     * Creates an HTML-friendly string for use in id's
     *
     * @param string $text
     * @return string
     * @access public
     */
    public function html_id($text)
    {
        return "'" . strtolower(preg_replace('/\s+/', '-', trim(preg_replace('/[^a-zA-z0-9-_\s]/', '', $text)))) . "'";
    }

    /**
     * Cleans text.
     *
     * @param string $text
     * @return string
     * @access public
     */
    public function clean($text)
    {
        return "'" . trim(str_replace("'", "\'", $text)) . "'";
    }

    /**
     * Cleans integers.
     *
     * @param string $text
     * @return string
     * @access public
     */
    public function clean_int($int)
    {
        $int = trim($this->clean($int), "'");
        if (empty($text) || !is_int($int)) {
            $int = 'Null';
        }
        return $int;
    }

    /**
     * Creates year values
     *
     * @param string $text
     * @return string
     * @access public
     */
    public function clean_year($text)
    {
        $text = trim($this->clean($text), "'");
        if (empty($text)) {
            $text = 'Null';
        }
        return $text;
    }

    /**
     * Cleans yes/no values
     *
     * @param string $text
     * @param string $default
     * @return string
     * @access public
     */
    public function clean_yn($text, $default)
    {
        $text = strtoupper(trim($this->clean($text), "'"));
        $text = empty($text) ? $default : $text;
        return "'" . $text . "'";
    }
}