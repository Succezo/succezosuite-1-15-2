module.exports = {
  content: ['./*.php', './{views,templates,public,includes,booking,p,auth}/**/*.php', './{js,data}/**/*.{js,php,json}'],
  safelist: [{pattern: /(?:bg|text|border)-(?:blue|green|red|gray|amber|purple|brand)-(?:50|100|200|300|400|500|600|700|800|900)/, variants:['hover','focus']}, {pattern: /(?:grid-cols|col-span)-[1-6]/, variants:['sm','md','lg']}],
  theme: {extend: {colors: {primary: 'var(--primary, #3b82f6)', brand: {50:'#eff6ff',100:'#dbeafe',200:'#bfdbfe',300:'#93c5fd',400:'#60a5fa',500:'#3b82f6',600:'#2563eb',700:'#1d4ed8',800:'#1e40af',900:'#1e3a8a'}}}}
};
