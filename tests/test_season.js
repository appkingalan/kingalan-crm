// Lịch trang trí theo mùa: đúng ngày bắt đầu, đúng ngày kết thúc. Chạy: node tests/test_season.js
const S = require('../public/assets/js/season.js');
const fs = require('fs');
const cases = {
  '2026-11-30': null, '2026-12-01': 'noel', '2026-12-25': 'noel', '2026-12-26': 'nam-moi', '2026-12-27': 'nam-moi',
  '2027-01-01': 'nam-moi', '2027-01-03': 'nam-moi', '2027-01-04': null, '2027-01-22': null, '2027-01-23': 'tet',
  '2027-02-06': 'tet', '2027-02-15': 'tet', '2027-02-16': null, '2027-03-03': 'sale', '2027-03-04': null, '2027-11-11': 'sale', '2027-11-12': null,
};
let bad = 0;
for (const [d, want] of Object.entries(cases)) {
  const got = S.of(...d.split('-').map(Number)).kind;
  if (got !== want) { bad++; console.log(`FAIL ${d}: ${got}, cần ${want}`); }
}
// ngày Tết ở JS và PHP phải giống nhau
const list = (f) => (fs.readFileSync(`${__dirname}/../${f}`, 'utf8').match(/\['2027-02-06'[^\]]+\]/) || [''])[0];
if (!list('app/Office.php') || list('app/Office.php') !== list('public/assets/js/season.js')) { bad++; console.log('FAIL ngày Tết trong Office.php khác season.js'); }
console.log(bad ? `${bad} lỗi` : 'OK season');
process.exit(bad ? 1 : 0);
