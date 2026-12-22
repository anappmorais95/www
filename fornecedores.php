-- Fornecedores para testes. CNPJs propositalmente inválidos.

INSERT INTO fornecedores (razao_social, nome_fantasia, cnpj, ativo)
SELECT 'Palco Sonoro Instrumentos Ltda.', 'Palco Sonoro', '00.000.000/0000-01', 1
FROM (SELECT 1) AS t
WHERE NOT EXISTS (SELECT 1 FROM fornecedores WHERE cnpj = '00.000.000/0000-01');

INSERT INTO fornecedores (razao_social, nome_fantasia, cnpj, ativo)
SELECT 'Luz de Cena Iluminação Ltda.', 'Luz de Cena', '00.000.000/0000-02', 1
FROM (SELECT 1) AS t
WHERE NOT EXISTS (SELECT 1 FROM fornecedores WHERE cnpj = '00.000.000/0000-02');

INSERT INTO fornecedores (razao_social, nome_fantasia, cnpj, ativo)
SELECT 'Rota do Show Transportes Ltda.', 'Rota do Show', '00.000.000/0000-03', 1
FROM (SELECT 1) AS t
WHERE NOT EXISTS (SELECT 1 FROM fornecedores WHERE cnpj = '00.000.000/0000-03');

INSERT INTO fornecedores (razao_social, nome_fantasia, cnpj, ativo)
SELECT 'Estrutura Viva Palcos e Tendas Ltda.', 'Estrutura Viva', '00.000.000/0000-04', 1
FROM (SELECT 1) AS t
WHERE NOT EXISTS (SELECT 1 FROM fornecedores WHERE cnpj = '00.000.000/0000-04');

INSERT INTO fornecedores (razao_social, nome_fantasia, cnpj, ativo)
SELECT 'Figurino em Cena Confecções Ltda.', 'Figurino em Cena', '00.000.000/0000-05', 1
FROM (SELECT 1) AS t
WHERE NOT EXISTS (SELECT 1 FROM fornecedores WHERE cnpj = '00.000.000/0000-05');

INSERT INTO fornecedores (razao_social, nome_fantasia, cnpj, ativo)
SELECT 'Acorde Certo Manutenção Musical Ltda.', 'Acorde Certo', '00.000.000/0000-06', 1
FROM (SELECT 1) AS t
WHERE NOT EXISTS (SELECT 1 FROM fornecedores WHERE cnpj = '00.000.000/0000-06');

INSERT INTO fornecedores (razao_social, nome_fantasia, cnpj, ativo)
SELECT 'Eco Áudio Locação de Equipamentos Ltda.', 'Eco Áudio', '00.000.000/0000-07', 1
FROM (SELECT 1) AS t
WHERE NOT EXISTS (SELECT 1 FROM fornecedores WHERE cnpj = '00.000.000/0000-07');

INSERT INTO fornecedores (razao_social, nome_fantasia, cnpj, ativo)
SELECT 'Cartaz Aberto Gráfica Ltda.', 'Cartaz Aberto', '00.000.000/0000-08', 1
FROM (SELECT 1) AS t
WHERE NOT EXISTS (SELECT 1 FROM fornecedores WHERE cnpj = '00.000.000/0000-08');


-- Ajusta os nomes já cadastrados
UPDATE fornecedores
SET nome_fantasia = TRIM(REPLACE(nome_fantasia, '(Fictício)', '')),
    razao_social = TRIM(REPLACE(razao_social, '(Fictício)', ''))
WHERE cnpj LIKE '00.000.000/0000-%';