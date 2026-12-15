<?php

/*
 * FileSender www.filesender.org
 *
 * Copyright (c) 2009-2012, AARNet, Belnet, HEAnet, SURFnet, UNINETT
 * All rights reserved.
 *
 * Redistribution and use in source and binary forms, with or without
 * modification, are permitted provided that the following conditions are met:
 *
 * *    Redistributions of source code must retain the above copyright
 *     notice, this list of conditions and the following disclaimer.
 * *    Redistributions in binary form must reproduce the above copyright
 *     notice, this list of conditions and the following disclaimer in the
 *     documentation and/or other materials provided with the distribution.
 * *    Neither the name of AARNet, Belnet, HEAnet, SURFnet and UNINETT nor the
 *     names of its contributors may be used to endorse or promote products
 *     derived from this software without specific prior written permission.
 *
 * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS"
 * AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
 * IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 * DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE
 * FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
 * DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
 * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY,
 * OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE
 * OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 */

// Require environment (fatal)
if (!defined('FILESENDER_BASE')) {
    die('Missing environment');
}

/**
 * Digests to verify the integrity of the chunks of a file
 * As at 2022 these are optionally used for non encrypted chunks.
 *
 */
class FileChunkDigest extends DBObject
{
    /**
     * Database map
     */
    protected static $dataMap = array(
        'fileid' => array(              // references files.id
            'type' => 'uint',
            'size' => 'medium',
            'primary' => true
        ),
        //
        // This is not part of the pk to allow arbitrary sha256 (many for a chunk)
        // it should be only 1 chunk number for each uploaded chunk in the web interface
        'chunknumber' => array(
            'type' => 'uint',
            'size' => 'big',
            'null' => true,
        ),
        'chunkoffset' => array(
            'type' => 'uint',
            'size' => 'big',
            'primary' => true
        ),
        'chunklength' => array(
            'type' => 'uint',
            'size' => 'big',
            'primary' => true
        ),
        'digestnameid' => array(       // references DBConstantChunkDigestNames.id 
            'type' => 'uint',
            'size' => 'medium',
            'null' => false
        ),
        'created' => array(
            'type' => 'datetime'
        ),
        'digest' => array(
            'type' => 'string',
            'size' => 64
        )
    );

    protected static $secondaryIndexMap = array(
        'fileid_offset' => array(    // allow looking up digest for a chunk
            'fileid' => array(),
            'chunkoffset' => array()
        ),
        'fileid_chunk' => array(    // allow looking up digest for a chunk-id
            'fileid' => array(),
            'chunknumber' => array()
        )
    );

    public static function getViewMap()
    {
        $a = array();
        foreach (array('mysql','pgsql') as $dbtype) {
            // fold the string digest name into the results to avoid secondary queries
            $a[$dbtype] = 'select data.*'
                        . ', DBConstantChunkDigestNames.description as digestname '
                        . '  from ' . self::getDBTable() . ' data '
                                          . ' join DBConstantChunkDigestNames  on DBConstantChunkDigestNames.id=data.digestnameid ';

        }
        return array( strtolower(self::getDBTable()) . 'view' => $a );
        
    }
    
    
    /**
     * Properties
     */
    protected $fileid = null;
    protected $chunknumber  = null;
    protected $chunkoffset  = null;
    protected $chunklength  = null;
    protected $created = 0;
    protected $digest  = null;
    protected $recordExisted = false;
    protected $digestnameid = 0;


    /**
     * Constructor
     *
     */
    protected function __construct($fileid=null, $offset=null, $length=null, $digest=null, $digestnameid = 0, $data = null)
    {
        $this->recordExisted = false;
        $this->created = time();
        if (!is_null($fileid) && !is_null($offset) && !is_null($length)) {
            // Load from database if id given
            $statement = DBI::prepare('SELECT * FROM '.self::getDBTable().' WHERE '
                . ' fileid = :fileid AND chunkoffset = :offset AND chunklength = :length');
            $statement->execute(array(':fileid' => $fileid,
                                      ':offset' => $offset,
                                      ':length' => $length ));
            $d = $statement->fetch();
            if( $d ) {
                $data = $d;
                $this->recordExisted = true;
            }
        }
        
        // Fill properties from provided data
        if ($data) {
            $this->fillFromDBData($data);
        }
    }

    /**
     * Return true if the configuration requests the use of chunk digests
     */
    public static function enabled()
    {
        $lt = Config::get('file_chunk_digest_enabled');
        if (is_null($lt) || (is_bool($lt) && !$lt)) {
            return false;
        } 
        return true;
    }

    public static function enabledVerify()
    {
        if( !self::enabled()) {
            return false;
        }
            
        return Config::isTrue('client_verify_sha256');
    }

    public static function enabledVerifyEncrypted()
    {
        if( !self::enabled()) {
            return false;
        }
            
        return Config::isTrue('client_verify_encrypted_sha256');
    }
    
    /**
     * Create a new digest for a chunk of a file
     *
     * @param DBObject: the target to be logged
     *
     */
    public static function create( $file, $offset, $length, $digest, $digestnameid )
    {
        
        if( !self::enabled()) {
            return null;
        }

        $fileid = $file->id;
        $ret = new self( $fileid, $offset, $length );
        $ret->fileid       = $fileid;
        $ret->chunknumber  = Storage::getChunkNumber( $file, $offset );
        $ret->chunkoffset  = $offset;
        $ret->chunklength  = $length;
        $ret->digest       = $digest;
        $ret->digestnameid = $digestnameid;
        

        $ret->save();
        return $ret;
    }

    /**
     * Override mostly for composite primary key
     */
    public function save()
    {
        if( $this->recordExisted ) {
            $this->updateRecord($this->toDBData(), array('fileid','chunkoffset','chunklength'));
        } else {
            // Create it otherwise and get primary key back
            $pks = $this->insertRecord($this->toDBData());
        }
    }

    
    /**
     * Get chunk metadata for a file
     *
     */
    public static function fromFile(File $file)
    {
        $s = DBI::prepare('SELECT * FROM filechunkdigestsview WHERE fileid = :fileid order by chunknumber asc');
        $s->execute(array(':fileid' => $file->id));
        $ret = array();
        foreach ($s->fetchAll() as $data) {
            $o = new self();
            $o->fillFromDBData($data);
            array_push( $ret, $o );
        }

        return $ret;
    }

    public function __get($property)
    {
        if (in_array($property, array(
            'fileid', 'chunkoffset', 'chunklength', 'chunknumber', 'digest', 'created', 'digestnameid'
        ))) {
            return $this->$property;
        }
        if (in_array($property, array( 'digestname' ))) {
            return DBConstantChunkDigestName::reverseLookup($this->digestnameid);
        }

        if (in_array($property, array( 'chunkstart' ))) {
            return $this->chunkoffset;
        }
        if (in_array($property, array( 'chunkend' ))) {
            return $this->chunkoffset + $this->chunklength;
        }

        throw new PropertyAccessException($this, $property);
    }    
}
