case when vn_stat.pdx like 'A00%' then 1 
when vn_stat.pdx like 'A01%' then 2
when vn_stat.pdx like 'A03%' then 3
when vn_stat.pdx like 'A06%' then 4
when vn_stat.pdx like 'A09%' then 5
when (vn_stat.pdx like 'A02%' or (vn_stat.pdx between 'A04' and 'A059') 
or (vn_stat.pdx between 'A07' and 'A089')) then 6
when vn_stat.pdx between 'A15' and 'A169' then 7
when vn_stat.pdx between 'A17' and 'A199' then 8
when vn_stat.pdx like 'A20%' then 9
when vn_stat.pdx like 'A23%' then 10
when vn_stat.pdx like 'A30%' then 11
when vn_stat.pdx like 'A33%' then 12
when vn_stat.pdx between 'A34' and 'A359' then 13
when vn_stat.pdx like 'A36%' then 14
when vn_stat.pdx like 'A37%' then 15
when vn_stat.pdx like 'A39%' then 16
when vn_stat.pdx between 'A40' and 'A419' then 17
when (vn_stat.pdx like 'A38%' or (vn_stat.pdx between 'A21' and 'A229') 
or (vn_stat.pdx between 'A24' and 'A289') or (vn_stat.pdx between 'A31' and 'A329')
or (vn_stat.pdx between 'A42' and 'A499')) then 18
when vn_stat.pdx like 'A50%' then 19
when vn_stat.pdx like 'A51%' then 20
when vn_stat.pdx between 'A52' and 'A539' then 21
when vn_stat.pdx like 'A54%' then 22
when vn_stat.pdx between 'A55' and 'A569' then 23
when vn_stat.pdx between 'A57' and 'A649' then 24
when vn_stat.pdx like 'A68%' then 25
when vn_stat.pdx like 'A71%' then 26
when vn_stat.pdx like 'A75%' then 27
when vn_stat.pdx like 'A80%' then 28
when vn_stat.pdx like 'A82%' then 29
when vn_stat.pdx between 'A83' and 'A869' then 30
when vn_stat.pdx like 'A95%' then 31
when ((vn_stat.pdx between 'A90' and 'A949') 
or (vn_stat.pdx between 'A96' and 'A999')) then 32
when vn_stat.pdx like 'B00%' then 33
when vn_stat.pdx between 'B01' and 'B029' then 34
when vn_stat.pdx like 'B05%' then 35
when vn_stat.pdx like 'B06%' then 36
when vn_stat.pdx like 'B16%' then 37
when (vn_stat.pdx like 'B15%' or (vn_stat.pdx between 'B17' and 'B199')) then 38
when vn_stat.pdx between 'B20' and 'B249' then 39
when vn_stat.pdx like 'B26%' then 40
when (vn_stat.pdx like 'A81%' or (vn_stat.pdx between 'A87' and 'A899')
or (vn_stat.pdx between 'B03' and 'B049') or (vn_stat.pdx between 'B07' and 'B099')
or (vn_stat.pdx between 'B27' and 'B349') or (vn_stat.pdx like 'B25%')) then 41
when vn_stat.pdx between 'B35' and 'B499' then 42
when vn_stat.pdx between 'B50' and 'B549' then 43
when vn_stat.pdx like 'B55%' then 44
when vn_stat.pdx between 'B56' and 'B579' then 45
when vn_stat.pdx like 'B65%' then 46
when vn_stat.pdx like 'B66%' then 47
when vn_stat.pdx like 'B67%' then 48
when vn_stat.pdx like 'B72%' then 49
when vn_stat.pdx like 'B73%' then 50 
when vn_stat.pdx like 'B74%' then 51
when vn_stat.pdx like 'B76%' then 52
when (vn_stat.pdx like 'B75%' or (vn_stat.pdx between 'B68' and 'B719')
or (vn_stat.pdx between 'B77' and 'B839')) then 53
when vn_stat.pdx like 'B90%' then 54
when vn_stat.pdx like 'B91%' then 55
when vn_stat.pdx like 'B92%' then 56
when (vn_stat.pdx like 'A74%' or (vn_stat.pdx like 'B94%') or (vn_stat.pdx like 'B99%')
or (vn_stat.pdx between 'A65' and 'A679') or (vn_stat.pdx between 'A69' and 'A70.9')
or (vn_stat.pdx between 'A77' and 'A799') or (vn_stat.pdx like 'A74%') or (vn_stat.pdx between 'B58' and 'B60.9')
or (vn_stat.pdx between 'B85' and 'B899') or (vn_stat.pdx like 'B64%') or (vn_stat.pdx like 'B94%')
or (vn_stat.pdx like 'B99%')) then 57
when vn_stat.pdx between 'C00' and 'C149' then 58
when vn_stat.pdx like 'C15%' then 59
when vn_stat.pdx like 'C16%' then 60
when vn_stat.pdx like 'C18%' then 61
when vn_stat.pdx between 'C19' and 'C21.9' then 62
when vn_stat.pdx like 'C22%' then 63
when vn_stat.pdx like 'C25%' then 64
when (vn_stat.pdx like 'C17%' or (vn_stat.pdx like 'C26%')
or (vn_stat.pdx between 'C23' and 'C249')) then 65
when vn_stat.pdx like 'C32%' then 66
when vn_stat.pdx between 'C33' and 'C349' then 67
when (vn_stat.pdx between 'C30' and 'C319' or (vn_stat.pdx between 'C37' and 'C399')) then 68
when vn_stat.pdx between 'C40' and 'C419' then 69
when vn_stat.pdx like 'C43%' then 70
when vn_stat.pdx like 'C44%' then 71
when vn_stat.pdx between 'C45' and 'C499' then 72
when vn_stat.pdx like 'C50%' then 73
when vn_stat.pdx like 'C53%' then 74
when vn_stat.pdx between 'C54' and 'C559' then 75
when (vn_stat.pdx between 'C51' and 'C529' or (vn_stat.pdx between 'C56' and 'C589')) then 76
when vn_stat.pdx like 'C61%' then 77
when (vn_stat.pdx like 'C60%' or (vn_stat.pdx between 'C62' and 'C639')) then 78
when vn_stat.pdx like 'C67%' then 79
when (vn_stat.pdx like 'C68%' or (vn_stat.pdx between 'C64' and 'C669')) then 80
when vn_stat.pdx like 'C69%' then 81
when vn_stat.pdx like 'C71%' then 82
when (vn_stat.pdx like 'C70%' or (vn_stat.pdx like 'C72%')) then 83
when (vn_stat.pdx like 'C97%' or (vn_stat.pdx between 'C73' and 'C809')) then 84
when vn_stat.pdx like 'C81%' then 85
when vn_stat.pdx between 'C82' and 'C859' then 86
when vn_stat.pdx between 'C91' and 'C959' then 87
when (vn_stat.pdx like 'C96%' or (vn_stat.pdx like 'C88%') or (vn_stat.pdx like 'C80%')) then 88
when vn_stat.pdx like 'D06%' then 89
when vn_stat.pdx between 'D22' and 'D239' then 90
when vn_stat.pdx like 'D24%' then 91
when vn_stat.pdx like 'D25%' then 92
when vn_stat.pdx like 'D27%' then 93
when vn_stat.pdx like 'D30%' then 94
when vn_stat.pdx like 'D33%' then 95
when (vn_stat.pdx like 'D26%' or (vn_stat.pdx between 'D00' and 'D059') 
or (vn_stat.pdx like 'D07%') or (vn_stat.pdx between 'D09' and 'D219') or (vn_stat.pdx between 'D28' and 'D299')
or (vn_stat.pdx between 'D31' and 'D329') or (vn_stat.pdx between 'D34' and 'D489')) then 96
when vn_stat.pdx like 'D50%' then 97
when ((vn_stat.pdx between 'D51' and 'D539') or (vn_stat.pdx between 'D55' and 'D649')) then 98
when vn_stat.pdx between 'D64' and 'D779' then 99
when ((vn_stat.pdx between 'D80' and 'D849') or (vn_stat.pdx like 'D86%') or (vn_stat.pdx like 'D89%')) then 100
when vn_stat.pdx between 'E00' and 'E029' then 101
when vn_stat.pdx like 'E05%' then 102
when (vn_stat.pdx between 'E03' and 'E049' or (vn_stat.pdx between 'E06' and 'E079')) then 103
when vn_stat.pdx between 'E10' and 'E149' then 104
when vn_stat.pdx between 'E40' and 'E469' then 105
when vn_stat.pdx like 'E50%' then 106
when vn_stat.pdx between 'E51' and 'E569' then 107
when vn_stat.pdx like 'E64%' then 108
when vn_stat.pdx like 'E66%' then 109
when vn_stat.pdx like 'E86%' then 110
when (vn_stat.pdx like 'E65%' or (vn_stat.pdx between 'E15' and 'E169') 
or (vn_stat.pdx between 'E20' and 'E329')or (vn_stat.pdx between 'E34' and 'E359')
or (vn_stat.pdx between 'E58' and 'E619') or (vn_stat.pdx like 'E63%') or (vn_stat.pdx like 'E65%')
or (vn_stat.pdx between 'E67' and 'E689') or (vn_stat.pdx between 'E70' and 'E809')
or (vn_stat.pdx between 'E83' and 'E859') or (vn_stat.pdx between 'E87' and 'E909')) then 111
when vn_stat.pdx between 'F00' and 'F039' then 112
when vn_stat.pdx like 'F10%' then 113
when vn_stat.pdx between 'F11' and 'F199' then 114
when ((vn_stat.pdx between 'F20' and 'F259') or (vn_stat.pdx between 'F28' and 'F299')) then 115
when ((vn_stat.pdx between 'F30' and 'F349') or (vn_stat.pdx between 'F38' and 'F399'))  then 116
when ((vn_stat.pdx between 'F40' and 'F459') or vn_stat.pdx like 'F48%')  then 117
when ((vn_stat.pdx between 'F70' and 'F739') or (vn_stat.pdx between 'F78' and 'F799')) then 118
when ((vn_stat.pdx between 'F04' and 'F079') or (vn_stat.pdx like 'F09%') or (vn_stat.pdx between 'F50' and 'F559')
or (vn_stat.pdx between 'F59' and 'F669') or (vn_stat.pdx between 'F68' and 'F699') 
or (vn_stat.pdx between 'F80' and 'F849') or (vn_stat.pdx between 'F88' and 'F959')
or (vn_stat.pdx between 'F98' and 'F999')) then 119
when vn_stat.pdx between 'G00' and 'G099' then 120
when vn_stat.pdx like 'G20%' then 121
when vn_stat.pdx like 'G30%' then 122
when vn_stat.pdx like 'G35%' then 123
when vn_stat.pdx between 'G40' and 'G419' then 124
when vn_stat.pdx between 'G43' and 'G449' then 125
when vn_stat.pdx like 'G45%' then 126
when vn_stat.pdx between 'G50' and 'G599' then 127
when vn_stat.pdx between 'G80' and 'G839' then 128
when (vn_stat.pdx between 'G10' and 'G139' or (vn_stat.pdx between 'G21' and 'G269')
or (vn_stat.pdx between 'G31' and 'G329') or (vn_stat.pdx between 'G36' and 'G379')
or (vn_stat.pdx between 'G40' and 'G479') or (vn_stat.pdx between 'G60' and 'G739')
or (vn_stat.pdx between 'G10' and 'G139') or (vn_stat.pdx between 'G21' and 'G269')
or (vn_stat.pdx between 'G31' and 'G329') or (vn_stat.pdx between 'G36' and 'G379')
or (vn_stat.pdx between 'G46' and 'G479') or (vn_stat.pdx between 'G60' and 'G649')
or (vn_stat.pdx between 'G70' and 'G739') or (vn_stat.pdx between 'G90' and 'G999')) then 129
when vn_stat.pdx between 'H00' and 'H019' then 130
when ((vn_stat.pdx between 'H10' and 'H119') or vn_stat.pdx like 'H13%')  then 131
when vn_stat.pdx between 'H15' and 'H199' then 132
when vn_stat.pdx between 'H25' and 'H289' then 133
when vn_stat.pdx like 'H33%' then 134
when (vn_stat.pdx like 'H40%' or (vn_stat.pdx like 'H42%')) then 135
when vn_stat.pdx between 'H49' and 'H509' then 136
when vn_stat.pdx like 'H52%' then 137
when vn_stat.pdx like 'H54%' then 138
when (vn_stat.pdx like 'H51%' or(vn_stat.pdx like 'H53%')or(vn_stat.pdx like 'H55%') 
or (vn_stat.pdx between 'H02' and 'H069') or (vn_stat.pdx between 'H30' and 'H329')
or (vn_stat.pdx between 'H34' and 'H369')or (vn_stat.pdx between 'H43' and 'H489') 
or (vn_stat.pdx between 'H57' and 'H599')
or (vn_stat.pdx between 'H20' and 'H229')) then 139
when vn_stat.pdx between 'H65' and 'H759' then 140
when vn_stat.pdx between 'H90' and 'H919' then 141
when (vn_stat.pdx between 'H60' and 'H629' or (vn_stat.pdx between 'H80' and 'H839')
or (vn_stat.pdx between 'H92' and 'H959')) then 142
when vn_stat.pdx between 'I00' and 'I029' then 143
when vn_stat.pdx between 'I05' and 'I099' then 144
when vn_stat.pdx like 'I10%' then 145
when ((vn_stat.pdx between 'I11' and 'I139') or vn_stat.pdx like 'I15%')  then 146
when vn_stat.pdx between 'I21' and 'I229' then 147
when (vn_stat.pdx like 'I20%' or (vn_stat.pdx between 'I23' and 'I259')) then 148
when vn_stat.pdx like 'I26%' then 149
when vn_stat.pdx between 'I44' and 'I499' then 150
when vn_stat.pdx like 'I50%' then 151
when (vn_stat.pdx between 'I27' and 'I289' or (vn_stat.pdx between 'I30' and 'I439')
or (vn_stat.pdx between 'I51' and 'I529')) then 152
when vn_stat.pdx between 'I60' and 'I629' then 153
when vn_stat.pdx like 'I63%' then 154
when vn_stat.pdx like 'I64%' then 155
when vn_stat.pdx between 'I65' and 'I699' then 156
when vn_stat.pdx like 'I70%' then 157
when vn_stat.pdx like 'I73%' then 158
when vn_stat.pdx like 'I74%' then 159
when (vn_stat.pdx between 'I71' and 'I729' or (vn_stat.pdx between 'I77' and 'I799')) then 160
when vn_stat.pdx between 'I80' and 'I829' then 161
when vn_stat.pdx like 'I83%' then 162
when vn_stat.pdx like 'I84%' then 163
when ((vn_stat.pdx between 'I85' and 'I899') or (vn_stat.pdx between 'I97' and 'I999') or vn_stat.pdx like 'I95%') then 164
when vn_stat.pdx between 'J02' and 'J039' then 165
when vn_stat.pdx like 'J04%' then 166
when (vn_stat.pdx between 'J00' and 'J019' or (vn_stat.pdx between 'J05' and 'J069')) then 167
when vn_stat.pdx between 'J10' and 'J119' then 168
when vn_stat.pdx between 'J120' and 'J189' then 169
when vn_stat.pdx between 'J20' and 'J219' then 170
when vn_stat.pdx like 'J32%' then 171
when (vn_stat.pdx between 'J30' and 'J319' or (vn_stat.pdx between 'J33' and 'J349')) then 172
when vn_stat.pdx like 'J35%' then 173
when vn_stat.pdx between 'J36' and 'J399' then 174
when vn_stat.pdx between 'J40' and 'J449' then 175
when vn_stat.pdx between 'J45' and 'J469' then 176
when vn_stat.pdx like 'J47%' then 177
when vn_stat.pdx between 'J60' and 'J659' then 178
when (vn_stat.pdx like 'J22%' or (vn_stat.pdx between 'J66' and 'J709')
or (vn_stat.pdx between 'J80' and 'J829') or (vn_stat.pdx between 'J84' and 'J869')
or (vn_stat.pdx between 'J90' and 'J969') or (vn_stat.pdx between 'J98' and 'J999')) then 179
when vn_stat.pdx like 'K02%' then 180
when (vn_stat.pdx between 'K00' and 'K019' or (vn_stat.pdx between 'K03' and 'K089')) then 181
when vn_stat.pdx between 'K09' and 'K149' then 182
when vn_stat.pdx between 'K25' and 'K279' then 183
when vn_stat.pdx like 'K29%' then 184
when (vn_stat.pdx like 'K28%' or (vn_stat.pdx between 'K20' and 'K239') 
or (vn_stat.pdx between 'K30' and 'K319')) then 185
when vn_stat.pdx between 'K35' and 'K389' then 186
when vn_stat.pdx like 'K40%' then 187
when vn_stat.pdx between 'K41' and 'K469' then 188
when vn_stat.pdx between 'K50' and 'K519' then 189
when vn_stat.pdx like 'K56%' then 190
when vn_stat.pdx like 'K57%' then 191
when ((vn_stat.pdx like 'K52%') or(vn_stat.pdx like 'K55%') or (vn_stat.pdx between 'K58' and 'K639')
or (vn_stat.pdx between 'K65' and 'K679'))  then 192
when vn_stat.pdx like 'K70%' then 193
when vn_stat.pdx between 'K71' and 'K779' then 194
when vn_stat.pdx between 'K80' and 'K819' then 195
when vn_stat.pdx between 'K85' and 'K869' then 196
when (vn_stat.pdx between 'K82' and 'K839' or (vn_stat.pdx between 'K90' and 'K939') or vn_stat.pdx like 'K87%')  then 197
when ((vn_stat.pdx between 'L00' and 'L059') or vn_stat.pdx like 'L08%')  then 198
when ((vn_stat.pdx between 'L10' and 'L149') or (vn_stat.pdx between 'L20' and 'L309')
or (vn_stat.pdx between 'L40' and 'L459') or (vn_stat.pdx between 'L50' and 'L609')
or (vn_stat.pdx between 'L62' and 'L689') or (vn_stat.pdx between 'L70' and 'L759')
or (vn_stat.pdx between 'L80' and 'L959') or (vn_stat.pdx between 'L97' and 'L999'))  then 199
when vn_stat.pdx between 'M05' and 'M149' then 200
when vn_stat.pdx between 'M15' and 'M199' then 201
when vn_stat.pdx between 'M20' and 'M219' then 202
when (vn_stat.pdx between 'M00' and 'M039' or (vn_stat.pdx between 'M22' and 'M259'))  then 203
when vn_stat.pdx between 'M30' and 'M369' then 204
when vn_stat.pdx between 'M50' and 'M519' then 205
when (vn_stat.pdx between 'M40' and 'M499' or (vn_stat.pdx between 'M53' and 'M549'))  then 206
when vn_stat.pdx between 'M60' and 'M799' then 207
when vn_stat.pdx between 'M80' and 'M859' then 208
when vn_stat.pdx like 'M86%' then 209
when vn_stat.pdx between 'M87' and 'M999' then 210
when vn_stat.pdx between 'N00' and 'N019' then 211
when vn_stat.pdx between 'N02' and 'N089' then 212
when vn_stat.pdx between 'N10' and 'N169' then 213
when vn_stat.pdx between 'N17' and 'N199' then 214
when vn_stat.pdx between 'N20' and 'N239' then 215
when vn_stat.pdx like 'N30%' then 216
when (vn_stat.pdx between 'N25' and 'N299' or (vn_stat.pdx between 'N31' and 'N399'))  then 217
when vn_stat.pdx like 'N40%' then 218
when vn_stat.pdx between 'N41' and 'N429' then 219
when vn_stat.pdx like 'N43%' then 220
when vn_stat.pdx like 'N47%' then 221
when (vn_stat.pdx between 'N44' and 'N469' or (vn_stat.pdx between 'N48' and 'N519'))  then 222
when vn_stat.pdx between 'N60' and 'N649' then 223
when vn_stat.pdx like 'N70%' then 224
when vn_stat.pdx like 'N72%' then 225
when (vn_stat.pdx like 'N71%' or (vn_stat.pdx between 'N73' and 'N779')) then 226
when vn_stat.pdx like 'N80%' then 227
when vn_stat.pdx like 'N81%' then 228
when vn_stat.pdx like 'N83%' then 229
when vn_stat.pdx between 'N91' and 'N929' then 230
when vn_stat.pdx like 'N95%' then 231
when vn_stat.pdx like 'N97%' then 232
when (vn_stat.pdx like 'N82%' or (vn_stat.pdx like 'N96%') 
or (vn_stat.pdx between 'N84' and 'N909') or (vn_stat.pdx between 'N93' and 'N949') 
or (vn_stat.pdx between 'N98' and 'N999')) then 233
when vn_stat.pdx like 'O03%' then 234
when vn_stat.pdx like 'O04%' then 235
when (vn_stat.pdx between 'O00' and 'O029' or (vn_stat.pdx between 'O05' and 'O089'))  then 236
when vn_stat.pdx between 'O10' and 'O169' then 237
when vn_stat.pdx between 'O44' and 'O469' then 238
when (vn_stat.pdx between 'O30' and 'O369' or (vn_stat.pdx between 'O40' and 'O439')
or (vn_stat.pdx between 'O47' and 'O489'))  then 239
when vn_stat.pdx between 'O64' and 'O669' then 240
when vn_stat.pdx like 'O72%' then 241
when (vn_stat.pdx between 'O20' and 'O299' or (vn_stat.pdx between 'O60' and 'O639')
or (vn_stat.pdx between 'O67' and 'O719') or (vn_stat.pdx between 'O73' and 'O759')
or (vn_stat.pdx between 'O81' and 'O849'))  then 242
when vn_stat.pdx like 'O80%' then 243
when vn_stat.pdx between 'O85' and 'O999' then 244
when vn_stat.pdx between 'P00' and 'P049' then 245
when vn_stat.pdx between 'P05' and 'P079' then 246
when vn_stat.pdx between 'P10' and 'P159' then 247
when vn_stat.pdx between 'P20' and 'P219' then 248
when vn_stat.pdx between 'P22' and 'P289' then 249
when vn_stat.pdx between 'P35' and 'P379' then 250
when vn_stat.pdx between 'P38' and 'P399' then 251
when vn_stat.pdx like 'P55%' then 252
when (vn_stat.pdx like 'P08%' or (vn_stat.pdx like 'P29%') or (vn_stat.pdx like 'P83%') 
or (vn_stat.pdx between 'P50' and 'P549')
or (vn_stat.pdx between 'P56' and 'P619')
or (vn_stat.pdx between 'P70' and 'P789')
or (vn_stat.pdx between 'P80' and 'P819')
or (vn_stat.pdx between 'P90' and 'P969'))  then 253
when vn_stat.pdx like 'Q05%' then 254
when (vn_stat.pdx between 'Q00' and 'Q049' or (vn_stat.pdx between 'Q06' and 'Q079'))  then 255
when vn_stat.pdx between 'Q20' and 'Q289' then 256
when vn_stat.pdx between 'Q35' and 'Q379' then 257
when vn_stat.pdx like 'Q41%' then 258
when (vn_stat.pdx between 'Q38' and 'Q409' or (vn_stat.pdx between 'Q42' and 'Q459'))  then 259
when vn_stat.pdx like 'Q53%' then 260
when (vn_stat.pdx between 'Q50' and 'Q529' or (vn_stat.pdx between 'Q54' and 'Q569')
or (vn_stat.pdx between 'Q60' and 'Q649'))  then 261
when vn_stat.pdx like 'Q65%' then 262
when vn_stat.pdx like 'Q66%' then 263
when vn_stat.pdx between 'Q67' and 'Q799' then 264
when (vn_stat.pdx between 'Q10' and 'Q189' or (vn_stat.pdx between 'Q30' and 'Q349')
or (vn_stat.pdx between 'Q80' and 'Q879') or vn_stat.pdx like 'Q89%' )  then 265
when ((vn_stat.pdx between 'Q90' and 'Q939') or (vn_stat.pdx between 'Q95' and 'Q999'))  then 266
when vn_stat.pdx like 'R10%' then 267
when vn_stat.pdx like 'R50%' then 268
when vn_stat.pdx like 'R54%' then 269
when (vn_stat.pdx between 'R00' and 'R079' or (vn_stat.pdx between 'R11' and 'R239')
or (vn_stat.pdx between 'R25' and 'R369') or (vn_stat.pdx between 'R39' and 'R499') 
or (vn_stat.pdx between 'R51' and 'R539') or (vn_stat.pdx between 'R55' and 'R659') 
or (vn_stat.pdx between 'R68' and 'R879') or (vn_stat.pdx between 'R89' and 'R699')
or (vn_stat.pdx between 'R98' and 'R999') or vn_stat.pdx like 'R09%' )  then 270
when vn_stat.pdx like 'S02%' then 271
when vn_stat.pdx like 'S22%' OR vn_stat.pdx like 'S32%'  OR vn_stat.pdx like 'T08%'  then 272
when vn_stat.pdx like 'S72%' then 273
when vn_stat.pdx like 'S42%' OR vn_stat.pdx like 'S52%' OR vn_stat.pdx like 'S62%'  OR vn_stat.pdx like 'S82%'  OR vn_stat.pdx like 'S92%'  OR vn_stat.pdx like 'T10%'  OR vn_stat.pdx like 'T12%' then 274
when vn_stat.pdx like 'T02%' then 275
when vn_stat.pdx like 'S03%' OR vn_stat.pdx like 'S23%'  OR vn_stat.pdx like 'S33%'  OR vn_stat.pdx like 'S43%'  OR vn_stat.pdx like 'S53%'  OR vn_stat.pdx like 'S63%'  OR vn_stat.pdx like 'S73%'  OR vn_stat.pdx like 'S83%'  OR vn_stat.pdx like 'S93%'  OR vn_stat.pdx like 'T03%'  then 276
when vn_stat.pdx like 'S05%' then 277
when vn_stat.pdx like 'S60%' then 278
when (vn_stat.pdx between 'S26' and 'S279' or (vn_stat.pdx between 'S36' and 'S379')) then 279 
when (vn_stat.pdx between 'S07' and 'S089' or (vn_stat.pdx like 'S28%') or (vn_stat.pdx like 'S38%')
or (vn_stat.pdx between 'S47' and 'S489') or (vn_stat.pdx between 'S57' and 'S589') 
or (vn_stat.pdx between 'S67' and 'S689') or (vn_stat.pdx between 'S77' and 'S789') 
or (vn_stat.pdx between 'S87' and 'S889') or (vn_stat.pdx between 'S97' and 'S989') 
or (vn_stat.pdx between 'T04' and 'T059'))  then 280
when (vn_stat.pdx like 'S04%' or (vn_stat.pdx like 'S99%') or (vn_stat.pdx like 'T09%')
or (vn_stat.pdx like 'T11%')    
or (vn_stat.pdx between 'S00' and 'S019') or (vn_stat.pdx between 'S09' and 'S219') 
or (vn_stat.pdx between 'S24' and 'S259') or (vn_stat.pdx between 'S29' and 'S319') 
or (vn_stat.pdx between 'S34' and 'S359') or (vn_stat.pdx between 'S39' and 'S419') 
or (vn_stat.pdx between 'S44' and 'S469') or (vn_stat.pdx between 'S49' and 'S519')
or (vn_stat.pdx between 'S54' and 'S569') or (vn_stat.pdx between 'S59' and 'S619') 
or (vn_stat.pdx between 'S64' and 'S669') or (vn_stat.pdx between 'S69' and 'S719') 
or (vn_stat.pdx between 'S74' and 'S769') or (vn_stat.pdx between 'S79' and 'S819') 
or (vn_stat.pdx between 'S84' and 'S869') or (vn_stat.pdx between 'S89' and 'S919') 
or (vn_stat.pdx between 'S94' and 'S969') or (vn_stat.pdx between 'T00' and 'T019')
or (vn_stat.pdx between 'T06' and 'T079') or (vn_stat.pdx between 'T13' and 'T149'))  then 281
when vn_stat.pdx between 'T15' and 'T199' then 282
when vn_stat.pdx between 'T20' and 'T329' then 283
when vn_stat.pdx between 'T36' and 'T509' then 284
when vn_stat.pdx between 'T51' and 'T659' then 285
when vn_stat.pdx like 'T74%' then 286
when (vn_stat.pdx between 'T33' and 'T359' 
or(vn_stat.pdx between 'T66' and 'T719') or (vn_stat.pdx like 'T73%') 
or(vn_stat.pdx like 'T75%') or (vn_stat.pdx like 'T78%')) then 287
when vn_stat.pdx between 'T79' and 'T889' then 288
when vn_stat.pdx between 'T90' and 'T989' then 289
when vn_stat.pdx between 'Z00' and 'Z049'or (vn_stat.pdx between 'Z080' and 'Z139') then 290
when vn_stat.pdx like 'Z21%' then 291
when (vn_stat.pdx like 'Z20%' or (vn_stat.pdx between 'Z220' and 'Z299')) then 292
when vn_stat.pdx like 'Z30%' then 293
when vn_stat.pdx between 'Z340' and 'Z369' then 294
when vn_stat.pdx like 'Z38%' then 295
when vn_stat.pdx like 'Z37%' or (vn_stat.pdx between 'Z390' and 'Z399') then 296
when vn_stat.pdx between 'Z400' and 'Z549' then 297
when ((vn_stat.pdx between 'Z310' and 'Z339')or (vn_stat.pdx between 'Z550' and 'Z659')
or(vn_stat.pdx between 'Z700' and 'Z769') or (vn_stat.pdx between 'Z800' and 'Z999')) then 298
when vn_stat.pdx like 'U071' then 299
else 0 END
