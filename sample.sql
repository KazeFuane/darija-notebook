-- Original teaching sample. Spellings are illustrative, not exhaustive.
CREATE TABLE words (
 id INTEGER PRIMARY KEY, arabic TEXT, latin TEXT, english TEXT,
 grammar TEXT, example TEXT, translation TEXT
);
CREATE TABLE variants (word_id INTEGER REFERENCES words(id), spelling TEXT);
INSERT INTO words VALUES
(1,'كيفاش','kifach','how','Question word · asks about manner','كيفاش جيتي؟','How did you get here?'),
(2,'فين','fin','where','Question word · asks about place','فين المحطة؟','Where is the station?'),
(3,'علاش','3lach','why','Question word · asks for a reason','علاش ضحكتي؟','Why did you laugh?'),
(4,'دابا','daba','now','Adverb · marks time','أنا هنا دابا.','I am here now.'),
(5,'بزاف','bzzaf','a lot','Adverb · expresses quantity','ضحكنا بزاف.','We laughed a lot.'),
(6,'دار','dar','house','Noun · feminine','هاد الدار كبيرة.','This house is big.'),
(7,'كتاب','ktab','book','Noun · masculine','فين الكتاب؟','Where is the book?'),
(8,'مشى','mcha','he went','Verb · perfective, third person masculine singular','مشى للسوق.','He went to the market.');
INSERT INTO variants VALUES
(1,'kifash'),(1,'kifesh'),(2,'fine'),(3,'3lash'),(3,'alach'),
(4,'dabaa'),(5,'bzaf'),(5,'bezzaf'),(6,'daar'),(7,'ketab'),(8,'msha');

-- One paired reading per teaching entry. IPA drafts use MSA pause forms.
CREATE TABLE readings (
 word_id INTEGER PRIMARY KEY REFERENCES words(id),
 darija_ipa TEXT, msa TEXT, msa_ipa TEXT, definition_en TEXT,
 definition_ary TEXT, definition_msa TEXT, example_msa TEXT
);
INSERT INTO readings VALUES
(1,'kifaʃ','كَيْفَ','kajfa','Asks about the way something happens.',
'كنسولو بها على الطريقة اللي وقع بها شي حاجة.','أداة للسؤال عن الطريقة أو الحال.','كيف وصلت إلى هنا؟'),
(2,'fin','أَيْنَ','ʔajna','Asks about a place.',
'كنسولو بها على البلاصة.','أداة للسؤال عن المكان.','أين المحطة؟'),
(3,'ʕlaʃ','لِمَاذَا','limaːðaː','Asks for a reason.',
'كنسولو بها على السبب.','أداة للسؤال عن السبب.','لماذا ضحكت؟'),
(4,'daba','الآنَ','alʔaːn','At the time of speaking.',
'فهاد الوقت اللي كنهضرو فيه.','في الوقت الحاضر.','أنا هنا الآن.'),
(5,'bəzzaːf','كَثِيرًا','kaθiːraː','To a great extent or in large amounts.',
'بكمية كبيرة ولا بدرجة كبيرة.','بكمية كبيرة أو بدرجة كبيرة.','ضحكنا كثيرًا.'),
(6,'daːr','بَيْت','bajt','A building where people live.',
'بلاصة فين كيسكنو الناس.','مبنى يسكن فيه الناس.','هذا البيت كبير.'),
(7,'ktaːb','كِتَاب','kitaːb','A set of pages bound together for reading.',
'مجموعة ديال الصفحات مجموعين باش نقراوهم.','مجموعة صفحات مجلّدة للقراءة.','أين الكتاب؟'),
(8,'mʃa','ذَهَبَ','ðahaba','Describes a man or boy going somewhere in the past.',
'كنقولوها على شي واحد اللي مشى لشي بلاصة.','فعل ماضٍ يدل على انتقال شخص إلى مكان آخر.','ذهب إلى السوق.');
